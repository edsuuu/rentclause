<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Domain\LeaseVersionStatus;
use App\Domain\Money;
use App\Domain\RefundStatus;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Support\BusinessClock;
use JsonException;

/**
 * Montado a cada pedido a partir do que não muda: contrato assinado, itens da cobrança e baixa. O estorno
 * marca o recibo, que nunca é apagado.
 */
final class ReceiptPdf
{
    public function __construct(private readonly PdfRenderer $renderer) {}

    /**
     * @throws JsonException
     */
    public function render(Receipt $receipt): string
    {
        $payment = $receipt->payment()->firstOrFail();
        $charge = $payment->charge()->firstOrFail();
        $lease = $charge->lease()->firstOrFail();
        $contract = $lease->versions()->where('status', LeaseVersionStatus::Signed)->reorder('number', 'desc')->firstOrFail()->contract();
        [$landlord, $tenant] = $contract['parties'];

        return $this->renderer->render(view('pdf.receipt', [
            'number' => $receipt->number,
            'landlord' => $landlord,
            'tenant' => $tenant,
            'address' => $contract['property']['address'],
            'competence' => $charge->competenceLabel(),
            'dueOn' => $charge->due_on->format('d/m/Y'),
            'items' => $charge->items()->get()->map(fn (ChargeItem $item): array => [
                'description' => $item->description,
                'amount' => Money::format($item->amount_cents),
            ])->all(),
            'chargeTotal' => Money::format($charge->total_cents),
            'parts' => $this->parts($payment, $charge),
            'amount' => Money::format($payment->amount_cents),
            'paidAt' => $payment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i'),
            'issuedAt' => $receipt->issued_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i'),
            'isSimulated' => $payment->provider === 'fake',
            'isManual' => $payment->provider === Payment::MANUAL,
            'refunds' => $payment->refunds()->where('status', RefundStatus::Done)->get()->map(fn (Refund $refund): array => [
                'amount' => Money::format($refund->amount_cents),
                'refundedOn' => $refund->refunded_at?->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
            ])->all(),
            'isFullyRefunded' => (int) $payment->refunds()->where('status', RefundStatus::Done)->sum('amount_cents') === $payment->amount_cents,
        ]));
    }

    /**
     * Como o valor pago foi repartido. Vazio quando a cobrança foi quitada de uma vez, sem atraso: aí os
     * itens já dizem tudo.
     *
     * @return array<int, array{description: string, amount: string}>
     */
    private function parts(Payment $payment, Charge $charge): array
    {
        $allocation = $payment->allocation();
        if ($allocation->principalCents === $charge->total_cents && $payment->amount_cents === $charge->total_cents) {
            return [];
        }

        $parts = [];
        foreach ([
            'Juros por atraso' => $allocation->interestCents,
            'Multa por atraso' => $allocation->fineCents,
            'Abatido dos itens acima' => $allocation->principalCents,
            'Pago a mais, a devolver' => $allocation->excessCents,
        ] as $description => $cents) {
            if ($cents > 0) {
                $parts[] = ['description' => $description, 'amount' => Money::format($cents)];
            }
        }

        return $parts;
    }
}
