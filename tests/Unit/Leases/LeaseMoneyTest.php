<?php

declare(strict_types=1);

use App\Domain\Adjustment;
use App\Domain\ExitFine;
use App\Domain\Percent;
use App\Domain\Settlement;

/*
 * Contrato de 100 dias, de 1º de janeiro a 10 de abril de 2027, para a proporção sair redonda.
 */
function exitFine(string $leavesOn, ?string $noticedOn = null, bool $isJobTransfer = false): int
{
    return ExitFine::proportional(300_000, new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-04-10'), new DateTimeImmutable($leavesOn), is_null($noticedOn) ? null : new DateTimeImmutable($noticedOn), $isJobTransfer);
}

it('cobra a multa de saída na proporção do que falta', function (string $leavesOn, int $expectedCents): void {
    expect(exitFine($leavesOn))->toBe($expectedCents);
})->with([
    'no primeiro dia' => ['2027-01-01', 297_000],
    'na metade' => ['2027-02-19', 150_000],
    'na véspera do fim' => ['2027-04-09', 3_000],
    'no último dia' => ['2027-04-10', 0],
    'depois do prazo' => ['2027-05-20', 0],
]);

it('dispensa a multa de quem o empregador transferiu e avisou 30 dias antes', function (): void {
    expect(exitFine('2027-02-19', '2027-01-20', true))->toBe(0)
        ->and(exitFine('2027-02-19', '2027-01-21', true))->toBe(150_000)
        ->and(exitFine('2027-02-19', null, true))->toBe(150_000)
        ->and(exitFine('2027-02-19', '2027-01-20'))->toBe(150_000);
});

it('cobra um mês em prazo indeterminado sem 30 dias de aviso', function (string $leavesOn, ?string $noticedOn, int $expectedCents): void {
    $cents = ExitFine::missingNotice(250_000, new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-12-31'), new DateTimeImmutable($leavesOn), is_null($noticedOn) ? null : new DateTimeImmutable($noticedOn));

    expect($cents)->toBe($expectedCents);
})->with([
    'sem aviso' => ['2028-03-31', null, 250_000],
    '29 dias antes' => ['2028-03-31', '2028-03-02', 250_000],
    '30 dias antes' => ['2028-03-31', '2028-03-01', 0],
    'ainda no prazo' => ['2027-12-31', null, 0],
]);

it('reajusta ao centavo e segue a cláusula quando o índice é negativo', function (): void {
    expect(Adjustment::apply(185_000, 483, false))->toBe(193_936)
        ->and(Adjustment::apply(185_000, 0, false))->toBe(185_000)
        ->and(Adjustment::apply(185_000, -250, false))->toBe(180_375)
        ->and(Adjustment::apply(185_000, -250, true))->toBe(185_000)
        ->and(Adjustment::apply(185_000, 483, true))->toBe(193_936);
});

it('acha o próximo aniversário, também para quem deixou passar um ano', function (string $day, string $expected): void {
    expect(Adjustment::anniversary(new DateTimeImmutable('2027-01-10'), new DateTimeImmutable($day))->format('Y-m-d'))->toBe($expected);
})->with([
    ['2027-06-01', '2028-01-10'],
    ['2028-01-10', '2028-01-10'],
    ['2028-01-11', '2029-01-10'],
]);

it('lê e escreve percentual sem adivinhar', function (): void {
    expect(Percent::parse('4,83'))->toBe(483)
        ->and(Percent::parse(' 4.8 % '))->toBe(480)
        ->and(Percent::parse('-0,5'))->toBe(-50)
        ->and(Percent::parse('−2'))->toBe(-200)
        ->and(Percent::parse('4,835'))->toBeNull()
        ->and(Percent::parse(''))->toBeNull()
        ->and(Percent::parse('abc'))->toBeNull()
        ->and(Percent::format(483))->toBe('4,83%')
        ->and(Percent::format(-50))->toBe('-0,5%')
        ->and(Percent::format(1000))->toBe('10%');
});

it('soma o acerto: positivo é do locador, negativo volta ao locatário', function (): void {
    $owed = new Settlement(openCharges: ['março de 2027' => 100_000], exitFineCents: 50_000, repairsCents: 20_000);
    $returned = new Settlement(openCharges: ['março de 2027' => 100_000], unusedDaysCents: 10_000, paidAfterKeysCents: 5_000, depositCents: 400_000);

    expect($owed->balanceCents())->toBe(170_000)
        ->and($returned->balanceCents())->toBe(-315_000)
        ->and($returned->items())->toHaveCount(4)
        ->and((new Settlement)->balanceCents())->toBe(0);
});
