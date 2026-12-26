<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Domain\AuditAction;
use App\Domain\LeaseStatus;
use App\Exceptions\AccountException;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\Notice;
use App\Models\PaymentAccount;
use App\Models\PropertyManager;
use App\Models\PropertyPhoto;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Leases\DraftLease;
use App\Services\Leases\ManageGuarantor;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;

/**
 * Apagar a conta tira o nome, o CPF, o e-mail e o acesso. O contrato assinado, com o recibo que sai dele, fica com
 * os dados da assinatura pelo prazo de guarda, porque é prova da outra parte também.
 *
 * ponytail: nada apaga sozinho o contrato quando o prazo de guarda vence; por isso a tela diz "pelo menos". O
 * primeiro só vence anos depois do primeiro encerramento.
 */
final class DeleteAccount
{
    public function __construct(
        private readonly ManageGuarantor $manageGuarantor,
        private readonly DraftLease $draftLease,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * Por que a conta não pode ser apagada agora. Acerto final sem resposta não impede.
     */
    public function refusal(User $user): ?string
    {
        $isParty = $this->leasesOf($user)->whereIn('status', [LeaseStatus::AwaitingSignature, LeaseStatus::Active])->exists();

        return $isParty ? 'Você faz parte de um contrato ativo ou esperando assinatura. Encerre ou cancele o contrato antes de apagar a conta.' : null;
    }

    /**
     * @throws AccountException
     * @throws LeaseException
     * @throws JsonException
     */
    public function delete(User $user): void
    {
        $photoPaths = DB::transaction(function () use ($user): array {
            User::query()->whereKey($user->id)->update(['updated_at' => now()]);
            $refusal = $this->refusal($user);
            if (! is_null($refusal)) {
                throw new AccountException($refusal);
            }

            $deletedEmail = "conta-{$user->id}@".User::DELETED_DOMAIN;
            $this->dropDrafts($user);
            $photoPaths = $this->dropProperties($user);

            Invitation::query()->open()->where(fn (Builder $query) => $query->where('landlord_id', $user->id)->orWhere('email', $user->email))->update(['canceled_at' => BusinessClock::now()]);
            Invitation::query()->where('email', $user->email)->update(['email' => $deletedEmail]);
            PropertyManager::query()->whereNull('revoked_at')->where(fn (Builder $query) => $query->where('landlord_id', $user->id)->orWhere('email', $user->email))->update(['revoked_at' => BusinessClock::now()]);
            PropertyManager::query()->where('email', $user->email)->update(['email' => $deletedEmail]);
            PaymentAccount::query()->where('landlord_id', $user->id)->delete();
            Notice::query()->waiting()->where('user_id', $user->id)->update(['discarded_at' => now()]);

            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill([
                'name' => 'Conta apagada',
                'cpf' => null,
                'email' => $deletedEmail,
                'email_verified_at' => null,
                'password' => Str::random(64),
                'remember_token' => null,
            ])->save();
            $this->auditLog->add($user, AuditAction::AccountDeleted, $user->id);

            return $photoPaths;
        }, 3);

        Storage::disk('local')->delete($photoPaths);
        Log::channel('daily')->info('[INFO] conta apagada', ['user_id' => $user->id]);
    }

    /**
     * Rascunho que ninguém assinou some. O que já teve assinatura, de um envio cancelado, fica como registro.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    private function dropDrafts(User $user): void
    {
        foreach ($this->leasesOf($user)->where('status', LeaseStatus::Draft)->get() as $lease) {
            if ($lease->guarantor_id === $user->id) {
                $this->manageGuarantor->remove($lease);

                continue;
            }
            if ($lease->guarantor_spouse_id === $user->id) {
                $lease->update(['guarantor_spouse_id' => null]);
                $this->draftLease->rebuild($lease->refresh());

                continue;
            }
            if ($lease->versions()->whereHas('signatures')->exists()) {
                continue;
            }

            Notice::query()->where('lease_id', $lease->id)->delete();
            Invitation::query()->where('lease_id', $lease->id)->update(['lease_id' => null]);
            $lease->versions()->delete();
            $lease->delete();
        }
    }

    /**
     * As fotos do imóvel saem todas. O endereço só sai se nenhum contrato aponta para ele.
     *
     * @return array<int, string>
     */
    private function dropProperties(User $user): array
    {
        $photos = PropertyPhoto::query()->whereRelation('property', 'landlord_id', $user->id);
        $photoPaths = $photos->pluck('path')->all();
        $photos->delete();

        $user->properties()
            ->whereDoesntHave('leases')
            ->whereNotIn('id', Invitation::query()->where('landlord_id', $user->id)->select('property_id'))
            ->delete();

        return $photoPaths;
    }

    /**
     * @return Builder<Lease>
     */
    private function leasesOf(User $user): Builder
    {
        return Lease::query()->where(fn (Builder $leases) => $leases
            ->where('landlord_id', $user->id)
            ->orWhere('tenant_id', $user->id)
            ->orWhere(fn (Builder $guaranteed) => $guaranteed->guaranteedBy($user)));
    }
}
