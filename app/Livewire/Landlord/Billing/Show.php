<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Billing;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Domain\PaymentRequestStatus;
use App\Domain\Percent;
use App\Domain\RefundMethod;
use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Livewire\Concerns\ReadsAmounts;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Refund;
use App\Models\User;
use App\Services\Billing\AmountDue;
use App\Services\Billing\CancelCharge;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\RefundPayment;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use App\Support\ChargeBill;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Uma cobrança do lado de quem recebe. O administrador lê; só o locador mexe. O valor digitado é o da baixa ou da
 * parte: o que falta é sempre a conta do servidor.
 */
final class Show extends Component
{
    use ReadsAmounts;

    #[Locked]
    public int $chargeId;

    #[Locked]
    public ?int $refundingId = null;

    public string $notice = '';

    public string $amount = '';

    public string $paidOn = '';

    public string $paymentReason = '';

    public string $partialAmount = '';

    public string $cancelReason = '';

    public string $refundAmount = '';

    public string $refundReason = '';

    public string $refundMethod = 'provider';

    public function mount(Charge $charge, AmountDue $amountDue): void
    {
        Gate::authorize('viewAsLandlord', $charge);
        $this->chargeId = $charge->id;
        $this->paidOn = BusinessClock::today()->toDateString();
        $this->amount = $this->inputAmount($amountDue->on($charge)->totalCents());
    }

    public function recordPayment(RecordManualPayment $recordManualPayment, AmountDue $amountDue): void
    {
        $charge = $this->managedCharge();
        $this->validate([
            'amount' => ['required', 'string', $this->moneyRule(1)],
            'paidOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessClock::today()->toDateString()],
            'paymentReason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $recordManualPayment->record($charge, (int) Money::parse($this->amount), CarbonImmutable::parse($this->paidOn), $this->paymentReason, $this->user());
        } catch (PaymentException $exception) {
            $this->addError('amount', $exception->getMessage());

            return;
        }

        $this->reset('paymentReason');
        $this->amount = $this->inputAmount($amountDue->on($charge->refresh())->totalCents());
        $this->notice = $charge->status === ChargeStatus::Paid ? 'Baixa registrada. A cobrança está paga e o recibo saiu.' : 'Baixa registrada. O recibo saiu e o que falta continua em aberto.';
    }

    /**
     * Troca o Pix e o boleto do locatário por um código da parte combinada.
     */
    public function requestPartial(StartPayment $startPayment): void
    {
        $charge = $this->managedCharge();
        $this->validate(['partialAmount' => ['required', 'string', $this->moneyRule(1)]]);

        try {
            $startPayment->start($charge, (int) Money::parse($this->partialAmount));
        } catch (PaymentException $exception) {
            $this->addError('partialAmount', $exception->getMessage());

            return;
        } catch (GatewayException $exception) {
            Log::channel('payments')->error('[ERRO] o provedor não respondeu ao emitir a parte', ['exception' => $exception, 'charge_id' => $charge->id]);
            $this->addError('partialAmount', GatewayException::SCREEN_MESSAGE);

            return;
        }

        $this->reset('partialAmount');
        $this->notice = 'Código da parte emitido. Ele aparece na tela do locatário no lugar do anterior.';
    }

    public function cancel(CancelCharge $cancelCharge): void
    {
        $charge = $this->managedCharge();
        $this->validate(['cancelReason' => ['required', 'string', 'max:255']]);

        try {
            $cancelCharge->cancel($charge, $this->cancelReason, $this->user());
        } catch (PaymentException $exception) {
            $this->addError('cancelReason', $exception->getMessage());

            return;
        }

        $this->reset('cancelReason');
        $this->notice = 'Cobrança cancelada. O Pix e o boleto dela saíram do ar.';
    }

    /**
     * Com excedente, o formulário já abre com o valor pago a mais e como devolução feita por fora.
     */
    public function startRefund(int $paymentId): void
    {
        $payment = $this->payment($this->managedCharge(), $paymentId);
        $excessCents = $this->excessLeft($payment);
        $this->resetErrorBag();
        $this->refundingId = $payment->id;
        $this->refundReason = $excessCents > 0 ? 'Devolução do que foi pago a mais' : '';
        $this->refundAmount = $this->inputAmount($excessCents > 0 ? $excessCents : $payment->amount_cents - $payment->refunded_cents);
        $this->refundMethod = $payment->provider === Payment::MANUAL || $excessCents > 0 ? RefundMethod::Manual->value : RefundMethod::Provider->value;
    }

    public function closeRefund(): void
    {
        $this->reset('refundingId', 'refundAmount', 'refundReason');
    }

    public function refund(RefundPayment $refundPayment, AmountDue $amountDue): void
    {
        $charge = $this->managedCharge();
        $payment = $this->payment($charge, (int) $this->refundingId);
        $this->validate([
            'refundAmount' => ['required', 'string', $this->moneyRule(1)],
            'refundReason' => ['required', 'string', 'max:255'],
            'refundMethod' => ['required', 'in:provider,manual'],
        ]);

        try {
            $refund = $refundPayment->refund($payment, (int) Money::parse($this->refundAmount), $this->refundReason, $this->user(), RefundMethod::from($this->refundMethod));
        } catch (PaymentException $exception) {
            $this->addError('refundAmount', $exception->getMessage());

            return;
        }

        $this->closeRefund();
        $this->amount = $this->inputAmount($amountDue->on($charge->refresh())->totalCents());
        $this->notice = $refund->status === RefundStatus::Done
            ? 'Devolução registrada. O recibo deste pagamento passa a mostrar o valor devolvido.'
            : 'Estorno pedido ao provedor. A tela muda quando ele confirmar.';
    }

    private function charge(): Charge
    {
        $charge = Charge::query()->with(['items', 'lease.property', 'lease.tenant'])->findOrFail($this->chargeId);
        Gate::authorize('viewAsLandlord', $charge);

        return $charge;
    }

    private function managedCharge(): Charge
    {
        $charge = $this->charge();
        Gate::authorize('manage', $charge);
        $this->reset('notice');

        return $charge;
    }

    private function payment(Charge $charge, int $paymentId): Payment
    {
        /** @var Payment $payment */
        $payment = $charge->payments()->with('refunds')->findOrFail($paymentId);

        return $payment;
    }

    /**
     * O que foi pago a mais e ainda não voltou.
     */
    private function excessLeft(Payment $payment): int
    {
        return $payment->excess_cents - (int) $payment->refunds->where('status', '!=', RefundStatus::Failed)->sum('excess_cents');
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function payments(Charge $charge): array
    {
        return $charge->payments()->with(['refunds', 'receipt'])->get()->map(function (Payment $payment): array {
            $allocation = $payment->allocation();
            $excessCents = $this->excessLeft($payment);

            return [
                'id' => $payment->id,
                'paidOn' => $payment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
                'amount' => Money::format($payment->amount_cents),
                'method' => match ($payment->provider) {
                    Payment::MANUAL => 'Baixa manual',
                    'fake' => 'Pix ou boleto simulado',
                    default => 'Pix ou boleto',
                },
                'reason' => $payment->reason,
                'parts' => array_map(fn (int $cents): string => Money::format($cents), array_filter([
                    'Aluguel e encargos' => $allocation->principalCents,
                    'Multa por atraso' => $allocation->fineCents,
                    'Juros por atraso' => $allocation->interestCents,
                    'Pago a mais' => $allocation->excessCents,
                ])),
                'excess' => $excessCents > 0 ? Money::format($excessCents) : null,
                'receipt' => $payment->receipt?->only(['id', 'number']),
                'canRefund' => $payment->refunded_cents < $payment->amount_cents,
                'refunds' => $payment->refunds->map(fn (Refund $refund): array => [
                    'id' => $refund->id,
                    'amount' => Money::format($refund->amount_cents),
                    'reason' => $refund->reason,
                    'status' => match ($refund->status) {
                        RefundStatus::Done => ($refund->method === RefundMethod::Manual ? 'Devolvido por fora em ' : 'Estornado em ').$refund->refunded_at?->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
                        RefundStatus::Pending => 'Esperando o provedor confirmar',
                        RefundStatus::Failed => 'Recusado pelo provedor',
                    },
                ])->all(),
            ];
        })->all();
    }

    /**
     * @return array<int, array{id: int, title: string, detail: string}>
     */
    private function requests(Charge $charge): array
    {
        return $charge->paymentRequests()->reorder('id', 'desc')->limit(10)->get()->map(fn (PaymentRequest $paymentRequest): array => [
            'id' => $paymentRequest->id,
            'title' => Money::format($paymentRequest->amount_cents).($paymentRequest->provider === 'fake' ? ', simulado' : ''),
            'detail' => match (true) {
                $paymentRequest->status === PaymentRequestStatus::Reserved => 'Gerando',
                $paymentRequest->status === PaymentRequestStatus::Paid => 'Pago',
                $paymentRequest->status === PaymentRequestStatus::Canceled => 'Cancelado',
                $paymentRequest->isPastExpiry() => 'Venceu em '.$paymentRequest->expires_on->format('d/m/Y'),
                default => 'Vale até '.$paymentRequest->expires_on->format('d/m/Y'),
            },
        ])->all();
    }

    public function render(AmountDue $amountDue): View
    {
        $charge = $this->charge();
        $due = $amountDue->on($charge);
        $payments = $this->payments($charge);
        $canManage = Gate::allows('manage', $charge);
        $isOpen = $charge->status === ChargeStatus::Open;

        return view('livewire.landlord.billing.show', [
            'property' => $charge->lease?->property?->name,
            'tenant' => $charge->lease?->tenant?->name,
            'dueOn' => $charge->due_on->format('d/m/Y'),
            'status' => $charge->statusLabel(),
            'isPaid' => $charge->status === ChargeStatus::Paid,
            'isOverdue' => $charge->isOverdue(),
            'canceledBecause' => $charge->status === ChargeStatus::Canceled ? $charge->cancel_reason : null,
            'bill' => ChargeBill::of($charge, $due),
            'lateFees' => Percent::format($charge->fine_basis_points).' de multa e '.Percent::format($charge->monthly_interest_basis_points).' de juros ao mês',
            'payments' => $payments,
            'requests' => $this->requests($charge),
            'today' => BusinessClock::today()->toDateString(),
            'canManage' => $canManage,
            'canReceive' => $canManage && $isOpen,
            'canCancel' => $canManage && $isOpen && $charge->settled_cents === 0,
        ]);
    }
}
