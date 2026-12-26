<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Recusa a cláusula e o ato contrários à lei. A mensagem sempre cita o artigo; a data em que cada um foi lido
 * no site do Planalto está em docs/decisions/E3.md.
 */
final class LeaseRules
{
    public const int MAX_DEPOSIT_RENTS = 3;

    public const int MAX_FINE_BASIS_POINTS = 1_000;

    /** Teto do sistema, por cautela: a taxa legal muda todo mês, e o limite por contrato depende dela. */
    public const int MAX_MONTHLY_INTEREST_BASIS_POINTS = 100;

    public const int NOTICE_DAYS = 30;

    private const int LONG_TERM_MONTHS = 30;

    private const int ADJUSTMENT_MONTHS = 12;

    /**
     * @throws LeaseRuleViolation
     */
    public static function assertBillingMode(BillingMode $billingMode, GuaranteeType $guaranteeType): void
    {
        if ($billingMode === BillingMode::Prepaid && $guaranteeType !== GuaranteeType::None) {
            throw new LeaseRuleViolation('Com garantia, o aluguel não pode ser cobrado antes de o mês terminar (Lei 8.245/1991, arts. 20 e 43, III). O vencimento no próprio mês só vale em contrato sem garantia (art. 42).');
        }
    }

    /**
     * @throws LeaseRuleViolation
     */
    public static function assertGuarantee(GuaranteeType $guaranteeType, int $depositCents, int $rentCents): void
    {
        if ($depositCents > 0 && $guaranteeType !== GuaranteeType::Deposit) {
            throw new LeaseRuleViolation('O contrato aceita uma garantia só. Caução junto com outra garantia torna a segunda nula (Lei 8.245/1991, art. 37, parágrafo único), e exigir as duas é contravenção (art. 43, II).');
        }

        if ($depositCents > self::MAX_DEPOSIT_RENTS * $rentCents) {
            throw new LeaseRuleViolation('A caução em dinheiro não passa de três meses de aluguel: aqui, até '.Money::format(self::MAX_DEPOSIT_RENTS * $rentCents).' (Lei 8.245/1991, art. 38, § 2º).');
        }
    }

    /**
     * @throws LeaseRuleViolation
     */
    public static function assertLateFees(int $fineBasisPoints, int $monthlyInterestBasisPoints): void
    {
        if ($fineBasisPoints < 0 || $fineBasisPoints > self::MAX_FINE_BASIS_POINTS) {
            throw new LeaseRuleViolation('A multa por atraso vai até 10% do valor devido (Decreto 22.626/1933, art. 9º).');
        }

        if ($monthlyInterestBasisPoints < 0 || $monthlyInterestBasisPoints > self::MAX_MONTHLY_INTEREST_BASIS_POINTS) {
            throw new LeaseRuleViolation('Os juros por atraso vão até 1% ao mês. A lei limita os juros combinados ao dobro da taxa legal (Decreto 22.626/1933, art. 1º), que muda todo mês; 1% é o teto deste sistema.');
        }
    }

    /**
     * @throws LeaseRuleViolation
     */
    public static function assertExitFine(int $rents, DateTimeImmutable $startsOn, DateTimeImmutable $endsOn): void
    {
        if ($rents < 0 || ($rents > 0 && self::monthsAfter($startsOn, $rents) > $endsOn->modify('+1 day'))) {
            throw new LeaseRuleViolation('A multa de saída não pode passar do que o contrato inteiro vale (Código Civil, art. 412).');
        }
    }

    /**
     * @throws LeaseRuleViolation
     */
    public static function assertRepossession(DateTimeImmutable $startsOn, DateTimeImmutable $endsOn, DateTimeImmutable $day, ?RepossessionBasis $basis): void
    {
        if ($day <= $endsOn) {
            throw new LeaseRuleViolation('Durante o prazo, o locador não pode retomar o imóvel (Lei 8.245/1991, art. 4º). O contrato vai até '.$endsOn->format('d/m/Y').'.');
        }

        $isLongTerm = self::isLongTerm($startsOn, $endsOn);
        if (is_null($basis) || $isLongTerm !== ($basis === RepossessionBasis::FreeTermination)) {
            throw new LeaseRuleViolation($isLongTerm
                ? 'Em contrato de 30 meses ou mais, a retomada depois do prazo se apoia no art. 46, § 2º, da Lei 8.245/1991.'
                : 'Em contrato de menos de 30 meses, a retomada depois do prazo precisa de um dos motivos do art. 47 da Lei 8.245/1991.');
        }

        if ($basis === RepossessionBasis::FiveYears && $day <= self::monthsAfter($startsOn, 60)) {
            throw new LeaseRuleViolation('Este motivo pede mais de cinco anos seguidos de locação (Lei 8.245/1991, art. 47, V).');
        }
    }

    /**
     * @throws LeaseRuleViolation
     */
    public static function assertAdjustment(DateTimeImmutable $lastChangedOn, DateTimeImmutable $startsOn): void
    {
        $allowedFrom = self::nextAdjustment($lastChangedOn);
        if ($startsOn < $allowedFrom) {
            throw new LeaseRuleViolation('Reajuste antes de 12 meses é nulo (Lei 10.192/2001, art. 2º, § 1º). Neste contrato, a partir de '.$allowedFrom->format('d/m/Y').'.');
        }
    }

    public static function nextAdjustment(DateTimeImmutable $lastChangedOn): DateTimeImmutable
    {
        return self::monthsAfter($lastChangedOn, self::ADJUSTMENT_MONTHS);
    }

    /**
     * Contrato de 30 meses ou mais acaba no fim do prazo e só vira indeterminado se o locatário fica mais de 30
     * dias (art. 46, § 1º). O mais curto vira no dia seguinte (art. 47).
     */
    public static function isIndefinite(DateTimeImmutable $startsOn, DateTimeImmutable $endsOn, DateTimeImmutable $day): bool
    {
        return $day > (self::isLongTerm($startsOn, $endsOn) ? $endsOn->modify('+30 days') : $endsOn);
    }

    public static function isLongTerm(DateTimeImmutable $startsOn, DateTimeImmutable $endsOn): bool
    {
        return $endsOn->modify('+1 day') >= self::monthsAfter($startsOn, self::LONG_TERM_MONTHS);
    }

    /**
     * A fiança de quem é casado pede a autorização do cônjuge, menos na separação absoluta (Código Civil, art.
     * 1.647, III). Na separação imposta pela lei a dispensa é discutida: aqui o sistema também pede.
     */
    public static function needsSpouse(MaritalStatus $maritalStatus, ?PropertyRegime $regime): bool
    {
        return $maritalStatus === MaritalStatus::Married && $regime !== PropertyRegime::AbsoluteSeparation;
    }

    /**
     * O dia de igual número $months depois ou, se o mês não o tiver, o seguinte (Código Civil, art. 132, § 3º).
     */
    private static function monthsAfter(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $month = $date->modify('first day of this month')->modify("+{$months} months");
        $day = (int) $date->format('j');

        return $day > (int) $month->format('t')
            ? $month->modify('first day of next month')
            : $month->modify('+'.($day - 1).' days');
    }
}
