<?php

declare(strict_types=1);

namespace App\Domain;

final class Cpf
{
    public static function normalize(string $value): ?string
    {
        $digits = (string) preg_replace('/[\s.-]/', '', $value);

        if (preg_match('/^\d{11}$/', $digits) !== 1 || preg_match('/^(\d)\1{10}$/', $digits) === 1) {
            return null;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($index = 0; $index < $length; $index++) {
                $sum += (int) $digits[$index] * ($length + 1 - $index);
            }

            if ((int) $digits[$length] !== $sum * 10 % 11 % 10) {
                return null;
            }
        }

        return $digits;
    }

    public static function format(string $digits): string
    {
        return (string) preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digits);
    }

    public static function mask(string $digits): string
    {
        return (string) preg_replace('/^\d{3}(\d{3})(\d{3})\d{2}$/', '***.$1.$2-**', $digits);
    }
}
