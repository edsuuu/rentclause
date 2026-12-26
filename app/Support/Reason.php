<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\PaymentException;
use DomainException;

/**
 * O motivo que a pessoa escreve ao mexer à mão no dinheiro ou no contrato. É obrigatório e fica gravado.
 */
final class Reason
{
    private const int MAX_LENGTH = 255;

    /**
     * @param  class-string<DomainException>  $exception  a da área de quem chama
     *
     * @throws DomainException
     */
    public static function from(string $reason, string $exception = PaymentException::class): string
    {
        $reason = mb_trim($reason);
        if ($reason === '' || mb_strlen($reason) > self::MAX_LENGTH) {
            throw new $exception('Escreva o motivo, com até '.self::MAX_LENGTH.' letras.');
        }

        return $reason;
    }
}
