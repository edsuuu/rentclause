<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Domain\Money;
use App\Models\Charge;
use App\Models\Consent;
use App\Models\DocumentAccess;
use App\Models\InspectionPhoto;
use App\Models\Lease;
use App\Models\MaintenanceMessage;
use App\Models\Payment;
use App\Models\Property;
use App\Models\PropertyManager;
use App\Models\Signature;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tudo o que o sistema guarda sobre uma pessoa, para ela levar. Nome, CPF e e-mail da outra parte não entram: o
 * contrato assinado, que tem os dois lados, ela baixa em PDF na página dele.
 */
final class ExportPersonalData
{
    /**
     * @return array<string, mixed>
     */
    public function of(User $user): array
    {
        return [
            'gerado_em' => $this->instant(BusinessClock::now()),
            'conta' => [
                'nome' => $user->name,
                'cpf' => $user->cpf,
                'email' => $user->email,
                'email_confirmado_em' => $this->instant($user->email_verified_at),
                'criada_em' => $this->instant($user->created_at?->toImmutable()),
            ],
            'aceites_de_privacidade' => Consent::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Consent $consent): array => [
                'versao_do_texto' => $consent->text_version,
                'aceito_em' => $this->instant($consent->accepted_at),
            ])->all(),
            'imoveis' => $user->properties()->orderBy('id')->get()->map(fn (Property $property): array => [
                'nome' => $property->name,
                'endereco' => $property->address(),
            ])->all(),
            'contratos' => $this->leases($user),
            'assinaturas' => Signature::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Signature $signature): array => [
                'nome' => $signature->name,
                'cpf' => $signature->cpf,
                'email' => $signature->email,
                'endereco_ip' => $signature->ip,
                'aparelho' => $signature->user_agent,
                'sha256_do_texto' => $signature->content_sha256,
                'assinado_em' => $this->instant($signature->signed_at),
            ])->all(),
            'fotos_de_vistoria_enviadas' => InspectionPhoto::query()->where('author_id', $user->id)->with('room')->orderBy('id')->get()->map(fn (InspectionPhoto $photo): array => [
                'comodo' => $photo->room?->name,
                'sha256' => $photo->sha256,
                'enviada_em' => $this->instant($photo->created_at?->toImmutable()),
            ])->all(),
            'mensagens_em_chamados' => MaintenanceMessage::query()->where('author_id', $user->id)->with('maintenanceRequest')->orderBy('id')->get()->map(fn (MaintenanceMessage $message): array => [
                'chamado' => $message->maintenance_request_id,
                'texto' => $message->body,
                'estado' => $message->new_status?->label(),
                'tem_foto' => ! is_null($message->photo_path),
                'enviada_em' => $this->instant($message->created_at),
            ])->all(),
            'administracoes' => PropertyManager::query()->where('manager_id', $user->id)->orderBy('id')->get()->map(fn (PropertyManager $manager): array => [
                'permissoes' => array_map(fn ($permission): string => $permission->label(), $manager->permissions()),
                'aceita_em' => $this->instant($manager->accepted_at),
                'encerrada_em' => $this->instant($manager->revoked_at),
            ])->all(),
            'documentos_abertos' => DocumentAccess::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (DocumentAccess $access): array => [
                'tipo' => $access->kind->value,
                'numero' => $access->subject_id,
                'aberto_em' => $this->instant($access->accessed_at),
            ])->all(),
        ];
    }

    /**
     * O fiador leva o contrato, sem as cobranças: ele também não as vê na tela.
     *
     * @return array<int, array<string, mixed>>
     */
    private function leases(User $user): array
    {
        return Lease::query()
            ->where(fn (Builder $leases) => $leases->visibleTo($user)->orWhere(fn (Builder $guaranteed) => $guaranteed->guaranteedBy($user)))
            ->with(['property', 'terms', 'charges.payments.receipt'])
            ->orderBy('id')
            ->get()
            ->map(fn (Lease $lease): array => [
                'numero' => $lease->id,
                'papel' => match ($user->id) {
                    $lease->landlord_id => 'locador',
                    $lease->tenant_id => 'locatário',
                    $lease->guarantor_id => 'fiador',
                    default => 'cônjuge do fiador',
                },
                'imovel' => $lease->property?->address(),
                'situacao' => $lease->status->label(),
                'comeco' => $lease->starts_on->toDateString(),
                'fim' => $lease->ends_on->toDateString(),
                'chaves_entregues_em' => $lease->keys_returned_on?->toDateString(),
                'cobrancas' => $lease->isVisibleTo($user) ? $lease->charges->map(fn (Charge $charge): array => $this->charge($charge))->all() : [],
            ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function charge(Charge $charge): array
    {
        return [
            'mes' => $charge->competence,
            'vencimento' => $charge->due_on->toDateString(),
            'valor' => Money::format($charge->total_cents),
            'situacao' => $charge->status->value,
            'pagamentos' => $charge->payments->map(fn (Payment $payment): array => [
                'valor' => Money::format($payment->amount_cents),
                'devolvido' => Money::format($payment->refunded_cents),
                'pago_em' => $this->instant($payment->paid_at),
                'recibo' => $payment->receipt?->number,
            ])->all(),
        ];
    }

    private function instant(?CarbonImmutable $instant): ?string
    {
        return $instant?->setTimezone(BusinessClock::TIMEZONE)->toIso8601String();
    }
}
