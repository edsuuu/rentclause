<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A conta do acerto final. O que o locatário deve é positivo; o que volta para ele, negativo.
 */
final readonly class Settlement
{
    public const string REPAIRS = 'Reparos';

    public const string DEPOSIT = 'Caução, com o rendimento da poupança (Lei 8.245/1991, art. 38, § 2º)';

    /**
     * @param  array<string, int>  $openCharges  mês de uso => valor do dia, com multa e juros
     */
    public function __construct(
        public array $openCharges = [],
        public int $unusedDaysCents = 0,
        public int $paidAfterKeysCents = 0,
        public int $exitFineCents = 0,
        public int $missingNoticeCents = 0,
        public int $repairsCents = 0,
        public int $depositCents = 0,
    ) {}

    /**
     * @return array<int, array{description: string, amount_cents: int}>
     */
    public function items(): array
    {
        $items = [];
        foreach ($this->openCharges as $label => $cents) {
            $items[] = ['description' => "Em aberto: aluguel de {$label}", 'amount_cents' => $cents];
        }

        foreach ([
            'Dias depois da entrega das chaves, já cobrados' => -$this->unusedDaysCents,
            'Pago por mês posterior à entrega das chaves' => -$this->paidAfterKeysCents,
            'Multa por sair antes do prazo, proporcional (Lei 8.245/1991, art. 4º)' => $this->exitFineCents,
            'Um mês pela falta do aviso de 30 dias (Lei 8.245/1991, art. 6º, parágrafo único)' => $this->missingNoticeCents,
            self::REPAIRS => $this->repairsCents,
            self::DEPOSIT => -$this->depositCents,
        ] as $description => $cents) {
            if ($cents !== 0) {
                $items[] = ['description' => $description, 'amount_cents' => $cents];
            }
        }

        return $items;
    }

    public function balanceCents(): int
    {
        return array_sum(array_column($this->items(), 'amount_cents'));
    }
}
