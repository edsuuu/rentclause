<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Domain\Money;
use App\Domain\Percent;
use Closure;

/**
 * Valor e percentual digitados em português, nos formulários de contrato.
 */
trait ReadsAmounts
{
    private const int MAX_CENTS = 100_000_000;

    private function moneyRule(int $minCents = 0): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($minCents): void {
            $cents = Money::parse((string) $value);
            if (is_null($cents) || $cents < $minCents || $cents > self::MAX_CENTS) {
                $fail('Escreva o valor como 1.850,00, entre '.Money::format($minCents).' e '.Money::format(self::MAX_CENTS).'.');
            }
        };
    }

    private function percentRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_null(Percent::parse((string) $value))) {
                $fail('Escreva o percentual como 4,83.');
            }
        };
    }

    private function inputAmount(int $cents): string
    {
        return $cents === 0 ? '' : mb_substr(Money::format($cents), 3);
    }

    private function inputPercent(int $basisPoints): string
    {
        return $basisPoints === 0 ? '' : mb_rtrim(Percent::format($basisPoints), '%');
    }
}
