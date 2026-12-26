<?php

declare(strict_types=1);

namespace App\Livewire\Tenant\Billing;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Livewire\Concerns\PaysCharge;
use App\Models\Charge;
use App\Models\Payment;
use App\Services\Billing\AmountDue;
use App\Support\BusinessClock;
use App\Support\ChargeBill;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Um mês do aluguel: a conta, o Pix e o boleto enquanto falta pagar, e o que já foi pago.
 */
final class Show extends Component
{
    use PaysCharge;

    #[Locked]
    public int $chargeId;

    public function mount(Charge $charge): void
    {
        Gate::authorize('pay', $charge);
        $this->chargeId = $charge->id;
    }

    private function payableCharge(): ?Charge
    {
        $charge = $this->charge();

        return $charge->status === ChargeStatus::Open ? $charge : null;
    }

    private function charge(): Charge
    {
        $charge = Charge::query()->with(['items', 'lease.property'])->findOrFail($this->chargeId);
        Gate::authorize('pay', $charge);

        return $charge;
    }

    public function render(AmountDue $amountDue): View
    {
        $charge = $this->charge();
        $due = $amountDue->on($charge);

        return view('livewire.tenant.billing.show', [
            'property' => $charge->lease?->property?->name,
            'competence' => $charge->competenceLabel(),
            'dueOn' => $charge->due_on->format('d/m/Y'),
            'status' => $charge->statusLabel(),
            'isOpen' => $charge->status === ChargeStatus::Open,
            'isPaid' => $charge->status === ChargeStatus::Paid,
            'isOverdue' => $charge->isOverdue(),
            'bill' => ChargeBill::of($charge, $due),
            'payment' => $this->payment($charge, $due->totalCents()),
            'payments' => $charge->payments()->with('receipt')->get()->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'amount' => Money::format($payment->amount_cents),
                'paidOn' => $payment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
                'refunded' => $payment->refunded_cents > 0 ? Money::format($payment->refunded_cents) : null,
                'receipt' => $payment->receipt?->only(['id', 'number']),
            ])->all(),
        ]);
    }
}
