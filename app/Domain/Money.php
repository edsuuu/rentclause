<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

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

    /**
     * Reais com ponto e duas casas, como "1850.05": o formato do Pix e do provedor.
     */
    public static function toDecimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    /**
     * O contrário de toDecimal(). Aceita "1850", "1850.5" e "1850.50", nunca menos de um centavo.
     */
    public static function fromDecimal(string $value): int
    {
        if (preg_match('/^(\d{1,'.self::MAX_REAIS_DIGITS.'})(?:\.(\d{1,2})0*)?$/', $value, $matches) !== 1) {
            throw new InvalidArgumentException('Valor em reais inválido.');
        }

        return (int) $matches[1] * 100 + (int) mb_str_pad($matches[2] ?? '', 2, '0');
    }
}
