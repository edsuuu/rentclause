<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\PaymentException;

/**
 * O motivo que a pessoa escreve ao mexer no dinheiro à mão. É obrigatório e fica gravado.
 */
final class Reason
{
    private const int MAX_LENGTH = 255;

    /**
     * @throws PaymentException
     */
    public static function from(string $reason): string
    {
        $reason = mb_trim($reason);
        if ($reason === '' || mb_strlen($reason) > self::MAX_LENGTH) {
            throw new PaymentException('Escreva o motivo, com até '.self::MAX_LENGTH.' letras.');
        }

        return $reason;
    }
}
