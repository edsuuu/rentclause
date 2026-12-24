<?php

declare(strict_types=1);

use App\Domain\BillingMode;
use App\Domain\BrCode;
use App\Domain\BusinessDays;
use App\Domain\Competence;
use App\Domain\ContentHash;
use App\Domain\Cpf;
use App\Domain\DueDate;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\Money;
use App\Domain\Proration;

it('formata e lê dinheiro em centavos, sem float', function (): void {
    expect(Money::format(123456789))->toBe('R$ 1.234.567,89')
        ->and(Money::format(5))->toBe('R$ 0,05')
        ->and(Money::format(-1000))->toBe('-R$ 10,00')
        ->and(Money::parse('1.850,00'))->toBe(185000)
        ->and(Money::parse(' R$ 1850 '))->toBe(185000)
        ->and(Money::parse('1850,5'))->toBe(185050)
        ->and(Money::parse('0'))->toBe(0)
        ->and(Money::parse('19,999'))->toBeNull()
        ->and(Money::parse('1.85'))->toBeNull()
        ->and(Money::parse('-10'))->toBeNull()
        ->and(Money::parse('99999999999'))->toBeNull()
        ->and(Money::parse('abc'))->toBeNull();
});

it('confere o dígito do CPF', function (): void {
    expect(Cpf::normalize('529.982.247-25'))->toBe('52998224725')
        ->and(Cpf::normalize('529.982.247-24'))->toBeNull()
        ->and(Cpf::normalize('111.111.111-11'))->toBeNull()
        ->and(Cpf::mask('52998224725'))->toBe('***.982.247-**');
});

it('anda de competência em competência', function (): void {
    $december = Competence::fromString('2026-12');

    expect($december->next()->toString())->toBe('2027-01')
        ->and($december->label())->toBe('dezembro de 2026')
        ->and(Competence::fromString('2028-02')->days())->toBe(29)
        ->and(Competence::fromDate(new DateTimeImmutable('2027-01-15'))->toString())->toBe('2027-01')
        ->and($december->isAfter(Competence::fromString('2026-11')))->toBeTrue()
        ->and($december->isAfter($december))->toBeFalse()
        ->and(fn () => Competence::fromString('2026-13'))->toThrow(InvalidArgumentException::class);
});

it('vence no mês seguinte quando o contrato é pós-pago', function (string $competence, int $dueDay, string $expected): void {
    $dueDate = DueDate::for(Competence::fromString($competence), BillingMode::Postpaid, $dueDay, new BusinessDays([]));

    expect($dueDate->format('Y-m-d'))->toBe($expected);
})->with([
    'janeiro com dia 5' => ['2027-01', 5, '2027-02-05'],
    'dezembro vira o ano' => ['2026-12', 5, '2027-01-05'],
    'dia 31 em fevereiro comum' => ['2027-01', 31, '2027-02-28'],
    'dia 31 em fevereiro bissexto' => ['2028-01', 31, '2028-02-29'],
    'dia 31 em mês de 30' => ['2027-03', 31, '2027-04-30'],
]);

it('no pré-pago, nunca vence antes do sexto dia útil', function (int $dueDay, array $holidays, string $expected): void {
    $dueDate = DueDate::for(Competence::fromString('2027-03'), BillingMode::Prepaid, $dueDay, new BusinessDays($holidays));

    expect($dueDate->format('Y-m-d'))->toBe($expected);
})->with([
    'dia 1 sem feriado' => [1, [], '2027-03-08'],
    'dia 1 com feriado na primeira semana' => [1, ['2027-03-03'], '2027-03-09'],
    'dia 1 com feriado que se repete todo ano' => [1, ['03-03'], '2027-03-09'],
    'feriado no fim de semana não muda nada' => [1, ['03-06'], '2027-03-08'],
    'dia combinado depois do sexto dia útil' => [15, [], '2027-03-15'],
]);

it('recusa cobrança antecipada com garantia, citando os artigos', function (GuaranteeType $guarantee): void {
    expect(fn () => LeaseRules::assertBillingMode(BillingMode::Prepaid, $guarantee))
        ->toThrow(LeaseRuleViolation::class, 'arts. 20 e 43, III');
})->with([GuaranteeType::Deposit, GuaranteeType::Guarantor, GuaranteeType::Insurance]);

it('aceita cobrança antecipada sem garantia e pós-paga com qualquer uma', function (): void {
    LeaseRules::assertBillingMode(BillingMode::Prepaid, GuaranteeType::None);
    foreach (GuaranteeType::cases() as $guarantee) {
        LeaseRules::assertBillingMode(BillingMode::Postpaid, $guarantee);
    }
})->throwsNoExceptions();

it('reparte o mês por dias sem perder centavo', function (): void {
    expect(Proration::share(310000, 15, 31, 31))->toBe(170000)
        ->and(Proration::share(185000, 1, 31, 31))->toBe(185000);

    foreach ([1, 99, 100001, 185037] as $cents) {
        foreach (range(2, 31) as $firstDay) {
            expect(Proration::share($cents, 1, $firstDay - 1, 31) + Proration::share($cents, $firstDay, 31, 31))->toBe($cents);
        }
    }
});

it('gera o mesmo hash para o mesmo conteúdo em outra ordem de chaves', function (): void {
    $content = ['b' => ['z' => 1, 'a' => 'ação'], 'a' => [3, 1, 2]];
    $sameContent = ['a' => [3, 1, 2], 'b' => ['a' => 'ação', 'z' => 1]];

    expect(ContentHash::canonicalJson($content))->toBe('{"a":[3,1,2],"b":{"a":"ação","z":1}}')
        ->and(ContentHash::of($content))->toBe(ContentHash::of($sameContent))
        ->and(ContentHash::of($content))->toBe(hash('sha256', '{"a":[3,1,2],"b":{"a":"ação","z":1}}'))
        ->and(ContentHash::of($content))->not->toBe(ContentHash::of([...$content, 'a' => [1, 2, 3]]));
});

it('calcula o CRC16 do Pix como nos exemplos conhecidos', function (): void {
    // "123456789" é o vetor de conferência do CRC-16/CCITT-FALSE. O segundo é o exemplo do Manual do
    // BR Code do Banco Central.
    $manual = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***6304';

    expect(BrCode::crc16('123456789'))->toBe('29B1')
        ->and(BrCode::crc16($manual))->toBe('1D3D');
});

it('monta um código Pix com valor, identificador e CRC16 que confere', function (): void {
    $code = BrCode::build(key: 'simulado@example.com', receiver: 'João Ação SIMULADO', city: 'São Paulo', amountCents: 185000, transactionId: 'RC123');

    expect($code)->toStartWith('000201')
        ->and($code)->toContain('0014br.gov.bcb.pix0120simulado@example.com')
        ->and($code)->toContain('54071850.00')
        ->and($code)->toContain('5918Joao Acao SIMULADO')
        ->and($code)->toContain('6009Sao Paulo')
        ->and($code)->toContain('62090505RC123')
        ->and(BrCode::crc16(mb_substr($code, 0, -4)))->toBe(mb_substr($code, -4));
});
