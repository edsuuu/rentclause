<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\BillingMode;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRuleViolation;
use App\Domain\Money;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Services\Invitations\InviteTenant;
use App\Services\Leases\DraftLease;
use App\Support\BusinessClock;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Form extends Component
{
    private const int MAX_CENTS = 100_000_000;

    /** Fiança entra na lista quando o fiador puder ser convidado e assinar. */
    private const array GUARANTEES = [GuaranteeType::None, GuaranteeType::Deposit, GuaranteeType::Insurance];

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
    }

    /**
     * Quem já tem conta com e-mail confirmado entra direto no rascunho. Para os outros, o que foi preenchido
     * vai num convite, e o rascunho nasce quando a pessoa aceita.
     *
     * @throws JsonException
     */
    public function save(DraftLease $draftLease, InviteTenant $inviteTenant): void
    {
        $this->tenantEmail = mb_strtolower(mb_trim($this->tenantEmail));
        $this->validate();

        $property = Property::query()->where('landlord_id', Auth::id())->findOrFail((int) $this->propertyId);
        $tenant = User::query()->where('email', $this->tenantEmail)->whereNotNull('email_verified_at')->first();
        if (is_null($this->leaseId) && (is_null($tenant) || ! is_null($this->invitationId))) {
            $this->saveInvitation($inviteTenant, $property);

            return;
        }

        if (is_null($tenant)) {
            $this->addError('tenantEmail', 'Não há conta com este e-mail confirmado. Para convidar outra pessoa, crie um contrato novo.');

            return;
        }

        try {
            $version = is_null($this->leaseId)
                ? $draftLease->create($property, $tenant, $this->terms())
                : $draftLease->update($this->draft()->latestVersion()->firstOrFail(), $property, $tenant, $this->terms());
        } catch (LeaseRuleViolation $exception) {
            $this->addError('billingMode', $exception->getMessage());

            return;
        } catch (LeaseException $exception) {
            $this->addError('lease', $exception->getMessage());

            return;
        }

        $this->redirectRoute('landlord.leases.show', $version->lease_id);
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
        } catch (LeaseRuleViolation $exception) {
            $this->addError('billingMode', $exception->getMessage());

            return;
        } catch (LeaseException|InvitationException $exception) {
            $this->addError('lease', $exception->getMessage());

            return;
        }

        $this->redirectRoute('landlord.leases.index');
    }

    private function invitation(int $id): Invitation
    {
        return Invitation::query()->where('landlord_id', Auth::id())->findOrFail($id);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'propertyId' => ['required', 'integer', Rule::exists('properties', 'id')->where('landlord_id', Auth::id())],
            'tenantEmail' => ['required', 'string', 'email', 'max:255'],
            'startsOn' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.BusinessClock::today()->subYear()->toDateString(),
                'before_or_equal:'.BusinessClock::today()->addYear()->toDateString(),
            ],
            'endsOn' => ['required', 'date_format:Y-m-d', 'after:startsOn', 'before_or_equal:'.BusinessClock::today()->addYears(30)->toDateString()],
            'dueDay' => ['required', 'integer', 'between:1,31'],
            'guaranteeType' => ['required', Rule::in(array_column(self::GUARANTEES, 'value'))],
            'billingMode' => ['required', Rule::enum(BillingMode::class)],
            'rent' => ['required', 'string', $this->moneyRule(100)],
            'condoFee' => ['nullable', 'string', $this->moneyRule()],
            'propertyTax' => ['nullable', 'string', $this->moneyRule()],
            'discount' => ['nullable', 'string', $this->moneyRule()],
        ];
    }

    private function moneyRule(int $minCents = 0): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($minCents): void {
            $cents = Money::parse((string) $value);
            if (is_null($cents) || $cents < $minCents || $cents > self::MAX_CENTS) {
                $fail('Escreva o valor como 1.850,00, entre '.Money::format($minCents).' e '.Money::format(self::MAX_CENTS).'.');
            }
        };
    }

    /**
     * @return array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}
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
        ];
    }

    private function draft(): Lease
    {
        return Lease::query()->where('landlord_id', Auth::id())->findOrFail($this->leaseId);
    }

    private function inputAmount(int $cents): string
    {
        return $cents === 0 ? '' : mb_substr(Money::format($cents), 3);
    }

    public function render(): View
    {
        return view('livewire.landlord.leases.form', [
            'isEditing' => ! is_null($this->leaseId),
            'isInviting' => ! is_null($this->invitationId),
            'properties' => Property::query()->where('landlord_id', Auth::id())->orderBy('name')->pluck('name', 'id')->all(),
            'guarantees' => array_map(fn (GuaranteeType $type): array => ['value' => $type->value, 'label' => $type->label()], self::GUARANTEES),
            'billingModes' => array_map(fn (BillingMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()], BillingMode::cases()),
        ]);
    }
}
