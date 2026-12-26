<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Money;
use App\Models\Charge;
use App\Models\Payment;
use App\Support\BusinessClock;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class PaymentReceivedMail extends Mailable
{
    public function __construct(private readonly Payment $payment, private readonly Charge $charge) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pagamento recebido: '.$this->charge->competenceLabel());
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.payment-received', with: [
            'property' => $this->charge->lease?->property?->name,
            'competence' => $this->charge->competenceLabel(),
            'amount' => Money::format($this->payment->amount_cents),
            'paidOn' => $this->payment->paid_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
            'receiptNumber' => $this->payment->receipt?->number,
            'excess' => $this->payment->excess_cents > 0 ? Money::format($this->payment->excess_cents) : null,
            'isSimulated' => $this->payment->provider === 'fake',
            'url' => route('tenant.receipts'),
        ]);
    }
}
