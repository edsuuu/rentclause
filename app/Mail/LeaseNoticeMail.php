<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Adjustment;
use App\Domain\Money;
use App\Domain\NoticeKind;
use App\Models\Lease;
use App\Support\BusinessClock;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use LogicException;

/**
 * Os avisos de contrato: reajuste, saída, recusa, encerramento e acerto.
 */
final class LeaseNoticeMail extends Mailable
{
    public function __construct(private readonly NoticeKind $kind, private readonly Lease $lease) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message()['subject']);
    }

    /**
     * @return array{subject: string, lines: array<int, string>, button: string, url: string}
     */
    private function message(): array
    {
        $property = $this->lease->property?->name;

        return match ($this->kind) {
            NoticeKind::AdjustmentDue => [
                'subject' => 'Reajuste do aluguel em '.$this->anniversary(),
                'lines' => ["O contrato de {$property} pode ser reajustado a partir de {$this->anniversary()}.", 'Consulte a variação acumulada do índice nos últimos 12 meses e informe o percentual. Sem isso, o aluguel continua o mesmo.'],
                'button' => 'Informar o percentual',
                'url' => route('landlord.leases.adjust', $this->lease),
            ],
            NoticeKind::RentAdjusted => [
                'subject' => 'O seu aluguel foi reajustado',
                'lines' => [$this->adjustedRent(), 'O termo do reajuste está na página do contrato. Cobrança já gerada não muda.'],
                'button' => 'Ver o contrato',
                'url' => route('tenant.leases.show', $this->lease),
            ],
            NoticeKind::ExitRequested => [
                'subject' => "Aviso de saída: {$property}",
                'lines' => ["O locatário de {$property} avisou que vai sair em {$this->lease->openExitRequest?->leaves_on->format('d/m/Y')}.", 'O contrato continua valendo até a entrega das chaves. Nesse dia, registre o encerramento.'],
                'button' => 'Ver o aviso',
                'url' => route('landlord.leases.show', $this->lease),
            ],
            NoticeKind::VersionDeclined => [
                'subject' => "Assinatura recusada: {$property}",
                'lines' => ["Uma das partes recusou assinar o documento de {$property}. O motivo está na página do contrato."],
                'button' => 'Ver o motivo',
                'url' => route('landlord.leases.show', $this->lease),
            ],
            NoticeKind::LeaseEnded => [
                'subject' => 'O seu contrato de aluguel foi encerrado',
                'lines' => ["O locador registrou a entrega das chaves de {$property} em {$this->lease->keys_returned_on?->format('d/m/Y')}.", 'Nenhuma cobrança nova nasce depois desse dia. O acerto final aparece na página do contrato quando o locador enviar.'],
                'button' => 'Ver o encerramento',
                'url' => route('tenant.leases.settlement', $this->lease),
            ],
            NoticeKind::SettlementSent => [
                'subject' => 'Acerto final do seu contrato de aluguel',
                'lines' => ["O locador enviou o acerto final de {$property}. Confira cada valor e responda se aceita ou contesta."],
                'button' => 'Conferir o acerto',
                'url' => route('tenant.leases.settlement', $this->lease),
            ],
            default => throw new LogicException("Aviso {$this->kind->value} não é de contrato."),
        };
    }

    private function anniversary(): string
    {
        return Adjustment::anniversary($this->lease->rentChangedOn(), BusinessClock::today())->format('d/m/Y');
    }

    private function adjustedRent(): string
    {
        $term = $this->lease->terms->last();

        return 'O aluguel de '.$this->lease->property?->name.' passa a '.Money::format($term->rent_cents ?? 0)." por mês a partir de {$term?->starts_on->format('d/m/Y')}, pelo índice do contrato.";
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.lease-notice', with: $this->message());
    }
}
