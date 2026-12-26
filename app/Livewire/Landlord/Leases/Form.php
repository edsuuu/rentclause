<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\AdjustmentIndex;
use App\Domain\BillingMode;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRuleViolation;
use App\Domain\ManagerPermission;
use App\Domain\Money;
use App\Domain\Percent;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Livewire\Concerns\ReadsAmounts;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Services\Invitations\InviteTenant;
use App\Services\Leases\DraftLease;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Form extends Component
{
    use ReadsAmounts;

    #[Locked]
    public ?int $leaseId = null;

    #[Locked]
    public ?int $invitationId = null;

    public string $propertyId = '';

    public string $tenantEmail = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public string $dueDay = '5';

    public string $guaranteeType = 'none';

    public string $billingMode = 'postpaid';

    public string $rent = '';

    public string $condoFee = '';

    public string $propertyTax = '';

    public string $discount = '';

    public string $deposit = '';

    public string $fine = '';

    public string $interest = '';

    public string $exitFineRents = '';

    public string $adjustmentIndex = 'ipca';

    public bool $keepsRentOnNegativeIndex = false;

    /**
     * @throws JsonException
     */
    public function mount(?Lease $lease = null, ?Invitation $invitation = null, string $propertyId = ''): void
    {
        if (! is_null($invitation) && $invitation->exists) {
            $this->invitationId = $this->invitation($invitation->id)->id;
            $this->propertyId = (string) $invitation->property_id;
            $this->tenantEmail = $invitation->email;
            $this->fillTerms($invitation->terms);

            return;
        }

        if (is_null($lease) || ! $lease->exists) {
            $this->propertyId = $propertyId;
            $this->startsOn = BusinessClock::today()->toDateString();
            $this->endsOn = BusinessClock::today()->addMonths(30)->subDay()->toDateString();

            return;
        }

        $this->leaseId = $lease->id;
        $this->propertyId = (string) $lease->property_id;
        $this->tenantEmail = $lease->tenant()->firstOrFail()->email;
        $this->fillTerms($lease->latestVersion()->firstOrFail()->contract());
    }

    /**
     * @param  array<string, mixed>  $contract
     */
    private function fillTerms(array $contract): void
    {
        $this->startsOn = $contract['starts_on'];
        $this->endsOn = $contract['ends_on'];
        $this->dueDay = (string) $contract['due_day'];
        $this->guaranteeType = $contract['guarantee_type'];
        $this->billingMode = $contract['billing_mode'];
        $this->rent = $this->inputAmount($contract['rent_cents']);
        $this->condoFee = $this->inputAmount($contract['condo_fee_cents']);
        $this->propertyTax = $this->inputAmount($contract['property_tax_cents']);
        $this->discount = $this->inputAmount($contract['discount_cents']);
        $this->deposit = $this->inputAmount($contract['deposit_cents'] ?? 0);
        $this->fine = $this->inputPercent($contract['fine_basis_points'] ?? 0);
        $this->interest = $this->inputPercent($contract['monthly_interest_basis_points'] ?? 0);
        $this->exitFineRents = (string) ($contract['exit_fine_rents'] ?? '');
        $this->adjustmentIndex = $contract['adjustment_index'] ?? AdjustmentIndex::None->value;
        $this->keepsRentOnNegativeIndex = $contract['keeps_rent_on_negative_index'] ?? false;
    }

    /**
     * Contrato novo sempre vira convite, com ou sem conta naquele e-mail. O rascunho traz nome e CPF, então só nasce
     * no aceite, e a resposta não conta ao locador quem já tem conta.
     *
     * @throws JsonException
     */
    public function save(DraftLease $draftLease, InviteTenant $inviteTenant): void
    {
        $this->tenantEmail = mb_strtolower(mb_trim($this->tenantEmail));
        $this->validate();

        $property = Property::query()->whereIn('landlord_id', $this->landlordIds())->findOrFail((int) $this->propertyId);
        if (is_null($this->leaseId)) {
            $this->saveInvitation($inviteTenant, $property);

            return;
        }

        $lease = $this->draft();
        $tenant = $lease->tenant()->firstOrFail();
        if ($this->tenantEmail !== $tenant->email) {
            $this->addError('tenantEmail', 'O locatário deste rascunho não muda. Para alugar a outra pessoa, crie um contrato novo: ela recebe um convite.');

            return;
        }

        try {
            $draftLease->update($lease->latestVersion()->firstOrFail(), $property, $tenant, $this->terms());
        } catch (LeaseRuleViolation|LeaseException $exception) {
            $this->addError('lease', $exception->getMessage());

            return;
        }

        $this->redirectRoute('landlord.leases.show', $lease->id);
    }

    /**
     * @throws JsonException
     */
    private function saveInvitation(InviteTenant $inviteTenant, Property $property): void
    {
        try {
            $invitation = is_null($this->invitationId)
                ? $inviteTenant->invite($property, $this->tenantEmail, $this->terms())
                : $inviteTenant->update($this->invitation($this->invitationId), $property, $this->tenantEmail, $this->terms());
            session()->flash('status', "Convite de {$invitation->email} guardado. O rascunho do contrato nasce quando a pessoa aceitar.");
        } catch (LeaseRuleViolation|LeaseException|InvitationException $exception) {
            $this->addError('lease', $exception->getMessage());

            return;
        }

        $this->redirectRoute('landlord.leases.index');
    }

    private function invitation(int $id): Invitation
    {
        return Invitation::query()->forTenant()->whereIn('landlord_id', $this->landlordIds())->findOrFail($id);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'propertyId' => ['required', 'integer', Rule::exists('properties', 'id')->whereIn('landlord_id', $this->landlordIds())],
            'tenantEmail' => ['required', 'string', 'email', 'max:255'],
            'startsOn' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.BusinessClock::today()->subYear()->toDateString(),
                'before_or_equal:'.BusinessClock::today()->addYear()->toDateString(),
            ],
            'endsOn' => ['required', 'date_format:Y-m-d', 'after:startsOn', 'before_or_equal:'.BusinessClock::today()->addYears(30)->toDateString()],
            'dueDay' => ['required', 'integer', 'between:1,31'],
            'guaranteeType' => ['required', Rule::enum(GuaranteeType::class)],
            'billingMode' => ['required', Rule::enum(BillingMode::class)],
            'rent' => ['required', 'string', $this->moneyRule(100)],
            'condoFee' => ['nullable', 'string', $this->moneyRule()],
            'propertyTax' => ['nullable', 'string', $this->moneyRule()],
            'discount' => ['nullable', 'string', $this->moneyRule()],
            'deposit' => ['exclude_unless:guaranteeType,deposit', 'required', 'string', $this->moneyRule(100)],
            'fine' => ['nullable', 'string', $this->percentRule()],
            'interest' => ['nullable', 'string', $this->percentRule()],
            'exitFineRents' => ['nullable', 'integer', 'between:0,12'],
            'adjustmentIndex' => ['required', Rule::enum(AdjustmentIndex::class)],
            'keepsRentOnNegativeIndex' => ['boolean'],
        ];
    }

    /**
     * @return array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int, deposit_cents: int, fine_basis_points: int, monthly_interest_basis_points: int, exit_fine_rents: int, adjustment_index: string, keeps_rent_on_negative_index: bool}
     */
    private function terms(): array
    {
        return [
            'starts_on' => $this->startsOn,
            'ends_on' => $this->endsOn,
            'due_day' => (int) $this->dueDay,
            'billing_mode' => $this->billingMode,
            'guarantee_type' => $this->guaranteeType,
            'rent_cents' => (int) Money::parse($this->rent),
            'condo_fee_cents' => (int) Money::parse($this->condoFee),
            'property_tax_cents' => (int) Money::parse($this->propertyTax),
            'discount_cents' => (int) Money::parse($this->discount),
            'deposit_cents' => $this->guaranteeType === GuaranteeType::Deposit->value ? (int) Money::parse($this->deposit) : 0,
            'fine_basis_points' => (int) Percent::parse($this->fine),
            'monthly_interest_basis_points' => (int) Percent::parse($this->interest),
            'exit_fine_rents' => (int) $this->exitFineRents,
            'adjustment_index' => $this->adjustmentIndex,
            'keeps_rent_on_negative_index' => $this->keepsRentOnNegativeIndex,
        ];
    }

    private function draft(): Lease
    {
        return Lease::query()->whereIn('landlord_id', $this->landlordIds())->findOrFail($this->leaseId);
    }

    /**
     * @return array<int, int>
     */
    private function landlordIds(): array
    {
        /** @var User $user */
        $user = Auth::user();

        return $user->landlordIdsFor(ManagerPermission::Leases);
    }

    public function render(): View
    {
        return view('livewire.landlord.leases.form', [
            'isEditing' => ! is_null($this->leaseId),
            'submitLabel' => match (true) {
                ! is_null($this->leaseId) => 'Salvar rascunho',
                ! is_null($this->invitationId) => 'Salvar convite',
                default => 'Enviar convite',
            },
            'properties' => Property::query()->whereIn('landlord_id', $this->landlordIds())->orderBy('name')->pluck('name', 'id')->all(),
            'guarantees' => array_map(fn (GuaranteeType $type): array => ['value' => $type->value, 'label' => $type->label()], GuaranteeType::cases()),
            'indexes' => array_map(fn (AdjustmentIndex $index): array => ['value' => $index->value, 'label' => $index->label()], AdjustmentIndex::cases()),
            'billingModes' => array_map(fn (BillingMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()], BillingMode::cases()),
        ]);
    }
}
