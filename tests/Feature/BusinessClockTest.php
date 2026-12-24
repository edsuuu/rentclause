<?php

declare(strict_types=1);

use App\Support\BusinessClock;

test('23h50 em Brasília ainda é o mesmo dia, mesmo já sendo amanhã em UTC', function (): void {
    BusinessClock::fix('2027-01-31 23:50');

    expect(BusinessClock::now()->toDateTimeString())->toBe('2027-02-01 02:50:00')
        ->and(BusinessClock::today()->toDateString())->toBe('2027-01-31');
});

test('depois de rodar em outra data, o relógio volta para onde estava', function (): void {
    BusinessClock::fix('2027-01-10 09:00');
    $inside = BusinessClock::at('2026-05-01 09:00', fn (): string => BusinessClock::today()->toDateString());

    expect($inside)->toBe('2026-05-01')->and(BusinessClock::today()->toDateString())->toBe('2027-01-10');
});

test('em produção ninguém fixa o relógio', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => BusinessClock::fix('2027-01-31 23:50'))->toThrow(LogicException::class);
});
