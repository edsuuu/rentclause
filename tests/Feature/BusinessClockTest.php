<?php

declare(strict_types=1);

use App\Support\BusinessClock;

test('23h50 em Brasília ainda é o mesmo dia, mesmo já sendo amanhã em UTC', function (): void {
    BusinessClock::fix('2027-01-31 23:50');

    expect(BusinessClock::now()->toDateTimeString())->toBe('2027-02-01 02:50:00')
        ->and(BusinessClock::today()->toDateString())->toBe('2027-01-31');
});

test('em produção ninguém fixa o relógio', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => BusinessClock::fix('2027-01-31 23:50'))->toThrow(LogicException::class);
});
