<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Um valor aberto nas partes que o formam. Serve para o que se deve, o que um pagamento abateu e o que
 * um estorno devolveu.
 */
final readonly class PaymentAllocation
{
    public function __construct(
        public int $principalCents = 0,
        public int $fineCents = 0,
        public int $interestCents = 0,
        public int $excessCents = 0,
    ) {}

    /**
     * Abate juros, multa e principal, nessa ordem (Código Civil, art. 354). O que passar do devido é
     * excedente a devolver.
     */
    public static function abate(int $amountCents, self $due): self
    {
        $interestCents = min($amountCents, $due->interestCents);
        $fineCents = min($amountCents - $interestCents, $due->fineCents);
        $principalCents = min($amountCents - $interestCents - $fineCents, $due->principalCents);

        return new self($principalCents, $fineCents, $interestCents, $amountCents - $interestCents - $fineCents - $principalCents);
    }

    /**
     * O caminho de volta: devolve primeiro o excedente e só depois reabre o principal, a multa e os juros.
     */
    public static function giveBack(int $amountCents, self $paid): self
    {
        $excessCents = min($amountCents, $paid->excessCents);
        $principalCents = min($amountCents - $excessCents, $paid->principalCents);
        $fineCents = min($amountCents - $excessCents - $principalCents, $paid->fineCents);

        return new self($principalCents, $fineCents, $amountCents - $excessCents - $principalCents - $fineCents, $excessCents);
    }

    public function minus(self $other): self
    {
        return new self(
            $this->principalCents - $other->principalCents,
            $this->fineCents - $other->fineCents,
            $this->interestCents - $other->interestCents,
            $this->excessCents - $other->excessCents,
        );
    }

    public function totalCents(): int
    {
        return $this->principalCents + $this->fineCents + $this->interestCents + $this->excessCents;
    }
}
