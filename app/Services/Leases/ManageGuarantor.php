<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\LeaseStatus;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SignatoryRole;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\User;
use App\Support\BusinessClock;
use Closure;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * O fiador e o cônjuge dele, enquanto o contrato é rascunho. Cada mudança refaz o texto do contrato.
 */
final class ManageGuarantor
{
    public function __construct(private readonly DraftLease $draftLease) {}

    /**
     * Quem aceitou o convite entra no contrato.
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function join(Lease $lease, SignatoryRole $role, User $user): Lease
    {
        return $this->change($lease, function (Lease $lease) use ($role, $user): array {
            $column = $role === SignatoryRole::Guarantor ? 'guarantor_id' : 'guarantor_spouse_id';
            if (! is_null($lease->{$column}) || in_array($user->id, [$lease->landlord_id, $lease->tenant_id, $lease->guarantor_id], true)) {
                throw new LeaseException('Esta pessoa já está no contrato, ou a vaga já foi preenchida.');
            }

            return $role === SignatoryRole::Guarantor
                ? ['guarantor_id' => $user->id]
                : ['guarantor_spouse_id' => $user->id, 'is_spouse_waived' => false];
        });
    }

    /**
     * O que o fiador declara. O sistema não confere certidão. Se o cônjuge deixou de ser preciso, sai do contrato.
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function declare(Lease $lease, MaritalStatus $maritalStatus, ?PropertyRegime $regime, User $guarantor): Lease
    {
        $isMarried = $maritalStatus === MaritalStatus::Married;
        if ($isMarried && is_null($regime)) {
            throw new LeaseException('Informe o regime de bens do casamento.');
        }

        return $this->change($lease, function (Lease $lease) use ($maritalStatus, $regime, $isMarried, $guarantor): array {
            if ($lease->guarantor_id !== $guarantor->id) {
                throw new LeaseException('Só o fiador declara o próprio estado civil.');
            }

            $values = ['guarantor_marital_status' => $maritalStatus, 'guarantor_property_regime' => $isMarried ? $regime : null];
            if (LeaseRules::needsSpouse($maritalStatus, $regime)) {
                return $values;
            }

            $this->cancelInvitations($lease, SignatoryRole::GuarantorSpouse);

            return [...$values, 'guarantor_spouse_id' => null, 'is_spouse_waived' => false];
        });
    }

    /**
     * O locador segue sem o cônjuge: a falta da autorização entra escrita no contrato.
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function waiveSpouse(Lease $lease): Lease
    {
        return $this->change($lease, function (Lease $lease): array {
            if (is_null($lease->guarantor_marital_status) || ! LeaseRules::needsSpouse($lease->guarantor_marital_status, $lease->guarantor_property_regime)) {
                throw new LeaseException('Esta fiança não depende da autorização de cônjuge.');
            }

            $this->cancelInvitations($lease, SignatoryRole::GuarantorSpouse);

            return ['guarantor_spouse_id' => null, 'is_spouse_waived' => true];
        });
    }

    /**
     * Tira o fiador, com tudo o que veio dele, para o locador convidar outro.
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function remove(Lease $lease): Lease
    {
        return $this->change($lease, function (Lease $lease): array {
            $this->cancelInvitations($lease, SignatoryRole::Guarantor);
            $this->cancelInvitations($lease, SignatoryRole::GuarantorSpouse);

            return [
                'guarantor_id' => null, 'guarantor_marital_status' => null, 'guarantor_property_regime' => null,
                'guarantor_spouse_id' => null, 'is_spouse_waived' => false,
            ];
        });
    }

    /**
     * @param  Closure(Lease): array<string, mixed>  $values
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    private function change(Lease $lease, Closure $values): Lease
    {
        return DB::transaction(function () use ($lease, $values): Lease {
            $lease = Lease::claim($lease->id);
            if ($lease->status !== LeaseStatus::Draft || $lease->guarantee_type !== GuaranteeType::Guarantor) {
                throw new LeaseException('Este contrato não está esperando fiador.');
            }

            $lease->update($values($lease));
            $this->draftLease->rebuild($lease->refresh());

            return $lease;
        }, 3);
    }

    private function cancelInvitations(Lease $lease, SignatoryRole $role): void
    {
        Invitation::query()->open()->where('lease_id', $lease->id)->where('role', $role)->update(['canceled_at' => BusinessClock::now()]);
    }
}
