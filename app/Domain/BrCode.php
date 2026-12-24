<?php

declare(strict_types=1);

namespace App\Domain;

use Transliterator;

/**
 * Código Pix copia e cola no formato EMV do Banco Central.
 */
final class BrCode
{
    public static function build(string $key, string $receiver, string $city, int $amountCents, string $transactionId): string
    {
        $code = self::field('00', '01')
            .self::field('26', self::field('00', 'br.gov.bcb.pix').self::field('01', $key))
            .self::field('52', '0000')
            .self::field('53', '986')
            .self::field('54', sprintf('%d.%02d', intdiv($amountCents, 100), $amountCents % 100))
            .self::field('58', 'BR')
            .self::field('59', self::ascii($receiver, 25))
            .self::field('60', self::ascii($city, 15))
            .self::field('62', self::field('05', $transactionId))
            .'6304';

        return $code.self::crc16($code);
    }

    /**
     * CRC-16/CCITT-FALSE: polinômio 0x1021, começando em 0xFFFF.
     */
    public static function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        foreach (unpack('C*', $payload) ?: [] as $byte) {
            $crc ^= $byte << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) !== 0 ? ($crc << 1) ^ 0x1021 : $crc << 1;
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    private static function field(string $id, string $value): string
    {
        return $id.sprintf('%02d', mb_strlen($value)).$value;
    }

    private static function ascii(string $value, int $maxLength): string
    {
        $ascii = (string) Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($value);

        return mb_trim(mb_substr((string) preg_replace('/[^\x20-\x7E]/', '', $ascii), 0, $maxLength));
    }
}
