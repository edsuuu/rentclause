<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\BillingMode;
use App\Domain\ContentHash;
use App\Domain\Cpf;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Domain\SignatoryRole;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use JsonException;

final class DraftLease
{
    private const array TERM_KEYS = [
        'starts_on', 'ends_on', 'due_day', 'billing_mode', 'guarantee_type',
        'rent_cents', 'condo_fee_cents', 'property_tax_cents', 'discount_cents',
        'fine_basis_points', 'monthly_interest_basis_points',
    ];

    /** A multa não passa do valor devido (Código Civil, art. 412). */
    private const int MAX_BASIS_POINTS = 10_000;

    public function __construct(private readonly ContractTemplate $template) {}

    /**
     * @param  array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int, fine_basis_points?: int, monthly_interest_basis_points?: int}  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function create(Property $property, User $tenant, array $terms): LeaseVersion
    {
        $content = $this->content($property, $tenant, $terms);

        return DB::transaction(function () use ($property, $tenant, $terms, $content): LeaseVersion {
            $lease = Lease::query()->create([
                ...$this->leaseColumns($property, $tenant, $terms),
                'status' => LeaseStatus::Draft,
            ]);

            return $lease->versions()->create([
                'number' => 1,
                'status' => LeaseVersionStatus::Draft,
                'content' => $content,
            ]);
        }, 3);
    }

    /**
     * @param  array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int, fine_basis_points?: int, monthly_interest_basis_points?: int}  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function update(LeaseVersion $version, Property $property, User $tenant, array $terms): LeaseVersion
    {
        $content = $this->content($property, $tenant, $terms);

        DB::transaction(function () use ($version, $property, $tenant, $terms, $content): void {
            $affectedRows = LeaseVersion::query()
                ->whereKey($version->id)
                ->where('status', LeaseVersionStatus::Draft)
                ->update(['content' => $content]);

            if ($affectedRows === 0) {
                throw new LeaseException('Este contrato já foi enviado para assinatura e não pode mais ser mudado.');
            }

            Lease::query()->whereKey($version->lease_id)->update($this->leaseColumns($property, $tenant, $terms));
        }, 3);

        return $version->refresh();
    }

    /**
     * O que dá para conferir antes de saber quem é o locatário. O convite usa também.
     *
     * @param  array<string, mixed>  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     */
    public function assertTerms(array $terms): void
    {
        if ($terms['ends_on'] <= $terms['starts_on']) {
            throw new LeaseException('O fim do contrato precisa ser depois do começo.');
        }

        if ($terms['discount_cents'] >= $terms['rent_cents'] + $terms['condo_fee_cents'] + $terms['property_tax_cents']) {
            throw new LeaseException('O desconto precisa ser menor que a soma dos valores do mês.');
        }

        foreach (['fine_basis_points', 'monthly_interest_basis_points'] as $key) {
            if (($terms[$key] ?? 0) < 0 || ($terms[$key] ?? 0) > self::MAX_BASIS_POINTS) {
                throw new LeaseException('A multa e os juros por atraso precisam ficar entre 0% e 100%.');
            }
        }

        LeaseRules::assertBillingMode(BillingMode::from($terms['billing_mode']), GuaranteeType::from($terms['guarantee_type']));
    }

    /**
     * @param  array<string, mixed>  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    private function content(Property $property, User $tenant, array $terms): string
    {
        $landlord = $property->landlord()->firstOrFail();
        if ($tenant->is($landlord)) {
            throw new LeaseException('O locatário precisa ser outra pessoa.');
        }

        $this->assertTerms($terms);

        $content = [
            'template' => ContractTemplate::VERSION,
            'parties' => [
                $this->party(SignatoryRole::Landlord, $landlord),
                $this->party(SignatoryRole::Tenant, $tenant),
            ],
            'property' => ['name' => $property->name, 'address' => $property->address(), 'city' => $property->city],
            ...array_intersect_key($terms, array_flip(self::TERM_KEYS)),
        ];

        return ContentHash::canonicalJson([...$content, 'clauses' => $this->template->clauses($content)]);
    }

    /**
     * @return array<string, int|string>
     *
     * @throws LeaseException
     */
    private function party(SignatoryRole $role, User $user): array
    {
        if (is_null($user->cpf)) {
            throw new LeaseException("Falta o CPF do {$role->label()} na conta dele.");
        }

        return [
            'role' => $role->value,
            'user_id' => $user->id,
            'name' => $user->name,
            'cpf' => Cpf::format($user->cpf),
            'email' => $user->email,
        ];
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array<string, mixed>
     */
    private function leaseColumns(Property $property, User $tenant, array $terms): array
    {
        return [
            'property_id' => $property->id,
            'landlord_id' => $property->landlord_id,
            'tenant_id' => $tenant->id,
            'guarantee_type' => $terms['guarantee_type'],
            'billing_mode' => $terms['billing_mode'],
            'due_day' => $terms['due_day'],
            'starts_on' => $terms['starts_on'],
            'ends_on' => $terms['ends_on'],
        ];
    }
}
