<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Percentual em pontos-base: 200 é 2%.
 */
final class Percent
{
    public static function format(int $basisPoints): string
    {
        $absolute = abs($basisPoints);
        $decimals = $absolute % 100 === 0 ? '' : ','.mb_rtrim(sprintf('%02d', $absolute % 100), '0');

        return ($basisPoints < 0 ? '-' : '').intdiv($absolute, 100).$decimals.'%';
    }

    /**
     * Lê "4,83", "4.83%" ou "-0,5". Devolve nulo quando não dá para ter certeza.
     */
    public static function parse(string $value): ?int
    {
        if (preg_match('/^([-−]?)\s*(\d{1,3})(?:[.,](\d{1,2}))?\s*%?$/u', mb_trim($value), $matches) !== 1) {
            return null;
        }

        $basisPoints = (int) $matches[2] * 100 + (int) mb_str_pad($matches[3] ?? '', 2, '0');

        return $matches[1] === '' ? $basisPoints : -$basisPoints;
    }
}
