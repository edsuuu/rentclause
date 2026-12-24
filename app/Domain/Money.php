<?php

declare(strict_types=1);

namespace App\Domain;

final class Money
{
    private const int MAX_REAIS_DIGITS = 9;

    public static function format(int $cents): string
    {
        $absolute = abs($cents);

        return sprintf('%sR$ %s,%02d', $cents < 0 ? '-' : '', number_format(intdiv($absolute, 100), 0, ',', '.'), $absolute % 100);
    }

    /**
     * Lê o que a pessoa digita, como "1.850,00" ou "1850". Devolve nulo quando não dá para ter certeza.
     */
    public static function parse(string $value): ?int
    {
        $pattern = '/^(?:R\$)?\s*(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/';
        if (preg_match($pattern, mb_trim($value), $matches) !== 1) {
            return null;
        }

        $reais = str_replace('.', '', $matches[1]);
        if (mb_strlen($reais) > self::MAX_REAIS_DIGITS) {
            return null;
        }

        return (int) $reais * 100 + (int) mb_str_pad($matches[2] ?? '', 2, '0');
    }
}
