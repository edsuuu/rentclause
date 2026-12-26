<?php

declare(strict_types=1);

namespace App\Services\Invitations;

use App\Domain\InvitationStatus;
use App\Domain\LeaseRuleViolation;
use App\Domain\SignatoryRole;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Property;
use App\Notifications\TenantInvitation;
use App\Services\Leases\DraftLease;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

/**
 * O link só existe no e-mail do convidado: nenhum método devolve o token, e o banco guarda só o hash.
 */
final class InviteTenant
{
    public const int VALID_DAYS = 7;

    private const int MAX_EMAILS_PER_HOUR = 20;

    public function __construct(private readonly DraftLease $draftLease) {}

    /**
     * @param  array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}  $terms
     *
     * @throws InvitationException
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function invite(Property $property, string $email, array $terms): Invitation
    {
        $this->assertCanInvite($property, $email, $terms);

        $open = Invitation::query()->open()->forTenant()->where('property_id', $property->id)->where('email', $email)->first();
        if (! is_null($open)) {
            return $this->update($open, $property, $email, $terms);
        }

        $this->assertCanSend($property->landlord_id);
        $token = Str::random(64);
        $invitation = Invitation::query()->create([
            'landlord_id' => $property->landlord_id,
            'property_id' => $property->id,
            'role' => SignatoryRole::Tenant,
            'email' => $email,
            'terms' => $terms,
            'token_hash' => self::hash($token),
            'expires_at' => BusinessClock::now()->addDays(self::VALID_DAYS),
        ]);

        return $this->send($invitation, $token);
    }

    /**
     * O link só continua o mesmo se está valendo na caixa da mesma pessoa. Vencido, sem e-mail entregue ou para outro
     * endereço, sai um novo.
     *
     * @param  array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}  $terms
     *
     * @throws InvitationException
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function update(Invitation $invitation, Property $property, string $email, array $terms): Invitation
    {
        $this->assertCanInvite($property, $email, $terms);
        $needsNewLink = $invitation->email !== $email || $invitation->status() !== InvitationStatus::Pending;
        if ($needsNewLink) {
            $this->assertCanSend($invitation->landlord_id);
        }

        $this->change($invitation, [
            'property_id' => $property->id,
            'email' => $email,
            'terms' => json_encode($terms, JSON_THROW_ON_ERROR),
        ]);

        return $needsNewLink ? $this->resend($invitation->refresh()) : $invitation->refresh();
    }

    /**
     * @throws InvitationException
     */
    public function resend(Invitation $invitation): Invitation
    {
        $this->assertCanSend($invitation->landlord_id);
        $token = Str::random(64);
        $this->change($invitation, [
            'token_hash' => self::hash($token),
            'expires_at' => BusinessClock::now()->addDays(self::VALID_DAYS),
            'sent_at' => null,
        ]);

        return $this->send($invitation->refresh(), $token);
    }

    /**
     * @throws InvitationException
     */
    public function cancel(Invitation $invitation): void
    {
        $this->change($invitation, ['canceled_at' => BusinessClock::now()]);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws InvitationException
     */
    private function change(Invitation $invitation, array $values): void
    {
        $affectedRows = Invitation::query()->whereKey($invitation->id)->open()->update($values);
        if ($affectedRows === 0) {
            throw new InvitationException('Este convite já foi aceito ou cancelado. Abra a lista de contratos de novo.');
        }
    }

    /**
     * @param  array<string, mixed>  $terms
     *
     * @throws InvitationException
     * @throws LeaseException
     * @throws LeaseRuleViolation
     */
    private function assertCanInvite(Property $property, string $email, array $terms): void
    {
        if ($property->landlord()->firstOrFail()->email === $email) {
            throw new LeaseException('O locatário precisa ser outra pessoa.');
        }

        $this->draftLease->assertTerms($terms);
    }

    /**
     * O endereço é digitado por quem convida: sem limite, a conta serviria para mandar e-mail a estranhos.
     *
     * @throws InvitationException
     */
    private function assertCanSend(int $landlordId): void
    {
        if (RateLimiter::tooManyAttempts("invitations:{$landlordId}", self::MAX_EMAILS_PER_HOUR)) {
            throw new InvitationException('Você mandou muitos convites nesta hora. Tente de novo mais tarde.');
        }
    }

    /**
     * O e-mail sai depois de gravar. Se ele falha, o convite fica e a tela oferece reenviar.
     *
     * @throws InvitationException
     */
    private function send(Invitation $invitation, string $token): Invitation
    {
        RateLimiter::hit("invitations:{$invitation->landlord_id}", 3600);

        try {
            Notification::route('mail', $invitation->email)->notify(new TenantInvitation($invitation, $token));
        } catch (Throwable $exception) {
            Log::channel('leases')->error('[ERRO] o e-mail do convite não saiu', ['exception' => $exception, 'invitation_id' => $invitation->id]);

            throw new InvitationException('O convite ficou guardado, mas o e-mail não saiu. Reenvie em alguns minutos.', previous: $exception);
        }

        $invitation->update(['sent_at' => BusinessClock::now()]);
        Log::channel('leases')->info('[INFO] convite enviado', ['invitation_id' => $invitation->id]);

        return $invitation;
    }
}
