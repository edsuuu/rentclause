<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Domain\LeaseVersionStatus;
use App\Domain\Money;
use App\Models\ChargeItem;
use App\Models\Receipt;
use App\Support\BusinessClock;
use JsonException;

/**
 * Montado a cada pedido a partir do que não muda: contrato assinado, itens da cobrança e baixa.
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
            'amount' => Money::format($payment->amount_cents),
            'paidAt' => $payment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i'),
            'issuedAt' => $receipt->issued_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y H:i'),
            'isSimulated' => $payment->provider === 'fake',
        ]));
    }
}
