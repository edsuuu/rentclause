<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Money;
use App\Domain\NoticeKind;
use App\Domain\PaymentAllocation;
use App\Models\Charge;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ChargeReminderMail extends Mailable
{
    public function __construct(
        private readonly NoticeKind $kind,
        private readonly Charge $charge,
        private readonly PaymentAllocation $due,
    ) {}

    public function envelope(): Envelope
    {
        $dueOn = $this->charge->due_on->format('d/m');

        return new Envelope(subject: match ($this->kind) {
            NoticeKind::DueToday => 'Seu aluguel vence hoje',
            NoticeKind::OneDayLate, NoticeKind::OneWeekLate => "Seu aluguel venceu em {$dueOn} e está em aberto",
            default => "Seu aluguel vence em {$dueOn}",
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.charge-reminder', with: [
            'property' => $this->charge->lease?->property?->name,
            'competence' => $this->charge->competenceLabel(),
            'dueOn' => $this->charge->due_on->format('d/m/Y'),
            'isOverdue' => $this->charge->isOverdue(),
            'principal' => Money::format($this->due->principalCents),
            'fine' => $this->due->fineCents > 0 ? Money::format($this->due->fineCents) : null,
            'interest' => $this->due->interestCents > 0 ? Money::format($this->due->interestCents) : null,
            'total' => Money::format($this->due->totalCents()),
            'url' => route('tenant.dashboard'),
        ]);
    }
}
