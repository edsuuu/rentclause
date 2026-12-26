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
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Domain\SignatoryRole;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Property;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use JsonException;

final class DraftLease
{
    private const array TERM_KEYS = [
        'starts_on', 'ends_on', 'due_day', 'billing_mode', 'guarantee_type',
        'rent_cents', 'condo_fee_cents', 'property_tax_cents', 'discount_cents',
        ...self::OPTIONAL_KEYS,
    ];

    private const array OPTIONAL_KEYS = [
        'fine_basis_points', 'monthly_interest_basis_points', 'deposit_cents', 'exit_fine_rents',
        'adjustment_index', 'keeps_rent_on_negative_index',
    ];

    private const array WITHOUT_GUARANTOR = [
        'guarantor_id' => null,
        'guarantor_marital_status' => null,
        'guarantor_property_regime' => null,
        'guarantor_spouse_id' => null,
        'is_spouse_waived' => false,
    ];

    public function __construct(private readonly ContractTemplate $template) {}

    /**
     * @param  array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int, fine_basis_points?: int, monthly_interest_basis_points?: int, deposit_cents?: int, exit_fine_rents?: int, adjustment_index?: string, keeps_rent_on_negative_index?: bool}  $terms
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
                'kind' => LeaseVersionKind::Contract,
                'status' => LeaseVersionStatus::Draft,
                'content' => $content,
            ]);
        }, 3);
    }

    /**
     * @param  array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int, fine_basis_points?: int, monthly_interest_basis_points?: int, deposit_cents?: int, exit_fine_rents?: int, adjustment_index?: string, keeps_rent_on_negative_index?: bool}  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function update(LeaseVersion $version, Property $property, User $tenant, array $terms): LeaseVersion
    {
        return $this->write($version, $property, $tenant, $terms);
    }

    /**
     * @param  array<string, mixed>  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    private function write(LeaseVersion $version, Property $property, User $tenant, array $terms): LeaseVersion
    {
        DB::transaction(function () use ($version, $property, $tenant, $terms): void {
            $lease = Lease::claim($version->lease_id);
            $content = $this->content($property, $tenant, $terms, $lease);
            if (LeaseVersion::claim($version->id)->status !== LeaseVersionStatus::Draft) {
                throw new LeaseException('Este contrato já foi enviado para assinatura e não pode mais ser mudado.');
            }

            LeaseVersion::query()->whereKey($version->id)->update(['content' => $content]);
            $lease->update($this->leaseColumns($property, $tenant, $terms));
            if ($lease->guarantee_type !== GuaranteeType::Guarantor) {
                $lease->update(self::WITHOUT_GUARANTOR);
                Invitation::query()->open()->where('lease_id', $lease->id)->update(['canceled_at' => BusinessClock::now()]);
            }
        }, 3);

        return $version->refresh();
    }

    /**
     * Refaz o texto do rascunho com as mesmas condições, depois que o fiador ou o cônjuge dele mudou.
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function rebuild(Lease $lease): LeaseVersion
    {
        $version = $lease->latestVersion()->firstOrFail();

        return $this->write($version, $lease->property()->firstOrFail(), $lease->tenant()->firstOrFail(), $version->contract());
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

        $guaranteeType = GuaranteeType::from($terms['guarantee_type']);
        if ($guaranteeType === GuaranteeType::Deposit && ($terms['deposit_cents'] ?? 0) < 1) {
            throw new LeaseException('Informe o valor da caução.');
        }

        LeaseRules::assertBillingMode(BillingMode::from($terms['billing_mode']), $guaranteeType);
        LeaseRules::assertGuarantee($guaranteeType, $terms['deposit_cents'] ?? 0, $terms['rent_cents']);
        LeaseRules::assertLateFees($terms['fine_basis_points'] ?? 0, $terms['monthly_interest_basis_points'] ?? 0);
        LeaseRules::assertExitFine($terms['exit_fine_rents'] ?? 0, CarbonImmutable::parse($terms['starts_on']), CarbonImmutable::parse($terms['ends_on']));
    }

    /**
     * @param  array<string, mixed>  $terms
     *
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    private function content(Property $property, User $tenant, array $terms, ?Lease $lease = null): string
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
                ...$this->guarantors($terms, $lease),
            ],
            'property' => ['name' => $property->name, 'address' => $property->address(), 'city' => $property->city],
            ...array_intersect_key($terms, array_flip(self::TERM_KEYS)),
            ...$this->guarantorStatement($terms, $lease),
        ];

        $people = array_column($content['parties'], 'user_id');
        if (count($people) !== count(array_unique($people))) {
            throw new LeaseException('A mesma pessoa não pode ter dois papéis no contrato.');
        }

        return ContentHash::canonicalJson([...$content, 'clauses' => $this->template->clauses($content)]);
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array<int, array<string, int|string>>
     *
     * @throws LeaseException
     */
    private function guarantors(array $terms, ?Lease $lease): array
    {
        if (is_null($lease) || $terms['guarantee_type'] !== GuaranteeType::Guarantor->value) {
            return [];
        }

        $parties = [];
        foreach ([[SignatoryRole::Guarantor, $lease->guarantor()->first()], [SignatoryRole::GuarantorSpouse, $lease->guarantorSpouse()->first()]] as [$role, $user]) {
            if (! is_null($user)) {
                $parties[] = $this->party($role, $user);
            }
        }

        return $parties;
    }

    /**
     * O que o fiador declarou, para a cláusula e para o conteúdo assinado.
     *
     * @param  array<string, mixed>  $terms
     * @return array<string, array<string, string|bool|null>>
     */
    private function guarantorStatement(array $terms, ?Lease $lease): array
    {
        if (is_null($lease?->guarantor_marital_status) || $terms['guarantee_type'] !== GuaranteeType::Guarantor->value) {
            return [];
        }

        return ['guarantor' => [
            'marital_status' => $lease->guarantor_marital_status->value,
            'property_regime' => $lease->guarantor_property_regime?->value,
            'is_spouse_waived' => $lease->is_spouse_waived,
        ]];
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
