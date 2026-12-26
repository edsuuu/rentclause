<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Linha digitável do boleto, no formato da Febraban: três campos com dígito próprio, o dígito geral do
 * código de barras, o fator de vencimento e o valor.
 */
final class DigitableLine
{
    private const int FIRST_FACTOR = 1000;

    private const int FACTOR_CYCLE = 9000;

    /**
     * @param  string  $bank  três dígitos
     * @param  string  $freeField  25 dígitos, à escolha do banco
     */
    public static function build(string $bank, DateTimeInterface $dueOn, int $amountCents, string $freeField): string
    {
        $value = self::dueFactor($dueOn).sprintf('%010d', $amountCents);
        $fields = [$bank.'9'.mb_substr($freeField, 0, 5), mb_substr($freeField, 5, 10), mb_substr($freeField, 15, 10)];

        return implode('', array_map(fn (string $field): string => $field.self::modulo10($field), $fields))
            .self::modulo11($bank.'9'.$value.$freeField)
            .$value;
    }

    /**
     * Dias desde 07/10/1997. O fator tem quatro dígitos e voltou a 1000 em 22/02/2025.
     */
    private static function dueFactor(DateTimeInterface $dueOn): string
    {
        $days = (int) new DateTimeImmutable('1997-10-07')->diff($dueOn)->days;

        return (string) (($days - self::FIRST_FACTOR) % self::FACTOR_CYCLE + self::FIRST_FACTOR);
    }

    private static function modulo10(string $digits): int
    {
        $sum = 0;
        foreach (array_reverse(mb_str_split($digits)) as $index => $digit) {
            $product = (int) $digit * ($index % 2 === 0 ? 2 : 1);
            $sum += intdiv($product, 10) + $product % 10;
        }

        return (10 - $sum % 10) % 10;
    }

    private static function modulo11(string $digits): int
    {
        $sum = 0;
        foreach (array_reverse(mb_str_split($digits)) as $index => $digit) {
            $sum += (int) $digit * ($index % 8 + 2);
        }
        $checkDigit = 11 - $sum % 11;

        return $checkDigit > 9 ? 1 : $checkDigit;
    }
}
