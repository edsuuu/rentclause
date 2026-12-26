<?php

declare(strict_types=1);

use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\RepossessionBasis;

function lawDay(string $date): DateTimeImmutable
{
    return new DateTimeImmutable($date);
}

it('aceita caução de três aluguéis e recusa um centavo a mais', function (): void {
    LeaseRules::assertGuarantee(GuaranteeType::Deposit, 555_000, 185_000);

    expect(fn () => LeaseRules::assertGuarantee(GuaranteeType::Deposit, 555_001, 185_000))
        ->toThrow(LeaseRuleViolation::class, 'art. 38, § 2º');
});

it('recusa caução junto com outra garantia', function (GuaranteeType $type): void {
    LeaseRules::assertGuarantee($type, 0, 185_000);

    expect(fn () => LeaseRules::assertGuarantee($type, 1, 185_000))->toThrow(LeaseRuleViolation::class, 'art. 37, parágrafo único');
})->with([GuaranteeType::None, GuaranteeType::Guarantor, GuaranteeType::Insurance]);

it('aceita multa de 10% e juros de 1%, e recusa um ponto a mais', function (): void {
    LeaseRules::assertLateFees(1_000, 100);

    expect(fn () => LeaseRules::assertLateFees(1_001, 0))->toThrow(LeaseRuleViolation::class, 'art. 9º')
        ->and(fn () => LeaseRules::assertLateFees(0, 101))->toThrow(LeaseRuleViolation::class, 'Decreto 22.626/1933')
        ->and(fn () => LeaseRules::assertLateFees(-1, 0))->toThrow(LeaseRuleViolation::class);
});

it('limita a multa de saída ao que o contrato vale', function (): void {
    LeaseRules::assertExitFine(6, lawDay('2027-01-01'), lawDay('2027-06-30'));

    expect(fn () => LeaseRules::assertExitFine(6, lawDay('2027-01-01'), lawDay('2027-06-29')))->toThrow(LeaseRuleViolation::class, 'art. 412')
        ->and(fn () => LeaseRules::assertExitFine(-1, lawDay('2027-01-01'), lawDay('2027-06-30')))->toThrow(LeaseRuleViolation::class);
});

it('recusa a retomada até o último dia do prazo, citando o art. 4º', function (string $keysOn): void {
    expect(fn () => LeaseRules::assertRepossession(lawDay('2027-01-01'), lawDay('2029-06-30'), lawDay($keysOn), RepossessionBasis::FreeTermination))
        ->toThrow(LeaseRuleViolation::class, 'art. 4º');
})->with(['no meio' => '2028-03-15', 'no último dia' => '2029-06-30']);

it('pede o art. 46 no contrato de 30 meses e o art. 47 no mais curto', function (): void {
    $startsOn = lawDay('2027-01-01');
    LeaseRules::assertRepossession($startsOn, lawDay('2029-06-30'), lawDay('2029-07-01'), RepossessionBasis::FreeTermination);
    LeaseRules::assertRepossession($startsOn, lawDay('2029-06-29'), lawDay('2029-06-30'), RepossessionBasis::OwnUse);

    expect(fn () => LeaseRules::assertRepossession($startsOn, lawDay('2029-06-30'), lawDay('2029-07-01'), RepossessionBasis::OwnUse))->toThrow(LeaseRuleViolation::class, 'art. 46, § 2º')
        ->and(fn () => LeaseRules::assertRepossession($startsOn, lawDay('2029-06-29'), lawDay('2029-06-30'), RepossessionBasis::FreeTermination))->toThrow(LeaseRuleViolation::class, 'art. 47')
        ->and(fn () => LeaseRules::assertRepossession($startsOn, lawDay('2029-06-29'), lawDay('2029-06-30'), null))->toThrow(LeaseRuleViolation::class, 'art. 47');
});

it('só aceita o motivo dos cinco anos depois de cinco anos', function (): void {
    LeaseRules::assertRepossession(lawDay('2027-01-01'), lawDay('2028-12-31'), lawDay('2032-01-02'), RepossessionBasis::FiveYears);

    expect(fn () => LeaseRules::assertRepossession(lawDay('2027-01-01'), lawDay('2028-12-31'), lawDay('2032-01-01'), RepossessionBasis::FiveYears))
        ->toThrow(LeaseRuleViolation::class, 'art. 47, V');
});

it('recusa reajuste aos 11 meses e 29 dias e aceita aos 12 meses', function (string $lastChangedOn, string $tooEarly, string $allowed): void {
    LeaseRules::assertAdjustment(lawDay($lastChangedOn), lawDay($allowed));

    expect(fn () => LeaseRules::assertAdjustment(lawDay($lastChangedOn), lawDay($tooEarly)))->toThrow(LeaseRuleViolation::class, 'Lei 10.192/2001, art. 2º, § 1º');
})->with([
    'contrato do dia 15' => ['2027-01-15', '2028-01-14', '2028-01-15'],
    'contrato de 1º de janeiro' => ['2027-01-01', '2027-12-31', '2028-01-01'],
    '29 de fevereiro' => ['2028-02-29', '2029-02-28', '2029-03-01'],
]);

it('vira prazo indeterminado no dia seguinte no contrato curto e depois de 30 dias no longo', function (): void {
    $startsOn = lawDay('2027-01-01');

    expect(LeaseRules::isIndefinite($startsOn, lawDay('2027-12-31'), lawDay('2027-12-31')))->toBeFalse()
        ->and(LeaseRules::isIndefinite($startsOn, lawDay('2027-12-31'), lawDay('2028-01-01')))->toBeTrue()
        ->and(LeaseRules::isIndefinite($startsOn, lawDay('2029-06-30'), lawDay('2029-07-30')))->toBeFalse()
        ->and(LeaseRules::isIndefinite($startsOn, lawDay('2029-06-30'), lawDay('2029-07-31')))->toBeTrue();
});

it('só dispensa o cônjuge de quem não é casado ou casou em separação absoluta', function (): void {
    foreach (PropertyRegime::cases() as $regime) {
        expect(LeaseRules::needsSpouse(MaritalStatus::Married, $regime))->toBe($regime !== PropertyRegime::AbsoluteSeparation, $regime->value);
    }

    expect(LeaseRules::needsSpouse(MaritalStatus::Married, null))->toBeTrue()
        ->and(LeaseRules::needsSpouse(MaritalStatus::Single, null))->toBeFalse()
        ->and(LeaseRules::needsSpouse(MaritalStatus::Widowed, null))->toBeFalse();
});
