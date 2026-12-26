<?php

declare(strict_types=1);

use App\Domain\BillingMode;
use App\Domain\BusinessDays;
use App\Domain\Competence;
use App\Domain\DigitableLine;
use App\Domain\DueDate;
use App\Domain\LateFees;
use App\Domain\Money;
use App\Domain\NoticeKind;
use App\Domain\PaymentAllocation;

function day(string $date): DateTimeImmutable
{
    return new DateTimeImmutable($date);
}

it('cobra 2% uma vez e 1% ao mês por dia', function (string $paidOn, int $fineCents, int $interestCents): void {
    $fees = new LateFees(fineBasisPoints: 200, monthlyInterestBasisPoints: 100);

    expect($fees->accrued(185_000, day('2027-02-05'), day($paidOn), []))
        ->toBe(['fine_cents' => $fineCents, 'interest_cents' => $interestCents]);
})->with([
    'no vencimento' => ['2027-02-05', 0, 0],
    '1 dia' => ['2027-02-06', 3_700, 61],
    '30 dias' => ['2027-03-07', 3_700, 1_850],
    '400 dias' => ['2028-03-11', 3_700, 24_666],
]);

it('conta os juros sobre o saldo de cada dia, e a multa sobre o que venceu aberto', function (): void {
    $fees = new LateFees(200, 100);
    $settlements = [
        ['day' => day('2027-02-15'), 'cents' => 60_000],
        ['day' => day('2027-02-01'), 'cents' => 40_000],
    ];

    // 100.000 por 10 dias e 40.000 por mais 20.
    expect($fees->accrued(140_000, day('2027-02-05'), day('2027-03-07'), $settlements))
        ->toBe(['fine_cents' => 2_000, 'interest_cents' => 600]);
});

it('volta a contar juros no dia em que o estorno reabre o saldo', function (): void {
    $settlements = [
        ['day' => day('2027-02-05'), 'cents' => 100_000],
        ['day' => day('2027-02-25'), 'cents' => -100_000],
    ];

    expect((new LateFees(200, 100))->accrued(100_000, day('2027-02-05'), day('2027-03-07'), $settlements))
        ->toBe(['fine_cents' => 0, 'interest_cents' => 333]);
});

it('abate juros, multa e principal, e devolve na ordem inversa', function (): void {
    $due = new PaymentAllocation(principalCents: 1_000, fineCents: 20, interestCents: 5);

    expect(PaymentAllocation::abate(4, $due))->toEqual(new PaymentAllocation(interestCents: 4))
        ->and(PaymentAllocation::abate(15, $due))->toEqual(new PaymentAllocation(fineCents: 10, interestCents: 5))
        ->and(PaymentAllocation::abate(125, $due))->toEqual(new PaymentAllocation(100, 20, 5))
        ->and(PaymentAllocation::abate(1_100, $due))->toEqual(new PaymentAllocation(1_000, 20, 5, 75));

    $paid = PaymentAllocation::abate(1_100, $due);
    expect(PaymentAllocation::giveBack(75, $paid))->toEqual(new PaymentAllocation(excessCents: 75))
        ->and(PaymentAllocation::giveBack(1_100, $paid))->toEqual($paid)
        ->and($paid->minus(PaymentAllocation::giveBack(500, $paid)))->toEqual(new PaymentAllocation(575, 20, 5));
});

it('troca centavos por reais com ponto sem perder nada', function (): void {
    foreach ([1, 10, 99, 100, 185_037, 19_999_999] as $cents) {
        expect(Money::fromDecimal(Money::toDecimal($cents)))->toBe($cents);
    }

    expect(Money::toDecimal(185_005))->toBe('1850.05')
        ->and(Money::fromDecimal('1850'))->toBe(185_000)
        ->and(Money::fromDecimal('1850.5'))->toBe(185_050)
        ->and(Money::fromDecimal('1850.500'))->toBe(185_050)
        ->and(fn () => Money::fromDecimal('1850.555'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromDecimal('1,85'))->toThrow(InvalidArgumentException::class);
});

it('monta a linha digitável com os dígitos que a Febraban pede', function (): void {
    $line = DigitableLine::build('999', day('2025-02-22'), 185_005, '0000000001234567890123456');

    // Exemplo de conferência dos três campos: módulo 10 calculado à mão para o primeiro (999900000 → 4).
    expect($line)->toHaveLength(47)
        ->and(mb_substr($line, 0, 10))->toBe('9999000004')
        ->and(mb_substr($line, 33))->toBe('10000000185005')
        ->and(mb_substr(DigitableLine::build('999', day('2025-02-21'), 1, str_repeat('0', 25)), 33, 4))->toBe('9999');
});

it('escolhe o passo da régua pelos dias até o vencimento', function (int $days, ?NoticeKind $kind): void {
    expect(NoticeKind::reminderFor($days))->toBe($kind);
})->with([
    [-6, null], [-5, NoticeKind::DueSoon], [-1, NoticeKind::DueSoon], [0, NoticeKind::DueToday],
    [1, NoticeKind::OneDayLate], [6, NoticeKind::OneDayLate], [7, NoticeKind::OneWeekLate], [14, null],
]);

it('vencimento no dia 31 cai no último dia dos meses menores', function (): void {
    $dueDays = [];
    for ($competence = Competence::fromString('2027-01'); ! $competence->isAfter(Competence::fromString('2028-01')); $competence = $competence->next()) {
        $dueDays[] = DueDate::for($competence, BillingMode::Postpaid, 31, new BusinessDays([]))->format('m-d');
    }

    expect($dueDays)->toBe(['02-28', '03-31', '04-30', '05-31', '06-30', '07-31', '08-31', '09-30', '10-31', '11-30', '12-31', '01-31', '02-29']);
});
