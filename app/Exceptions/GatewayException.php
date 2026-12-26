<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * O provedor não respondeu ou respondeu algo que não dá para aproveitar. O resultado é desconhecido, a
 * operação pode ter acontecido lá, a não ser que $wasRefused diga que ele recusou.
 */
final class GatewayException extends RuntimeException
{
    public const string SCREEN_MESSAGE = 'O provedor de pagamento não respondeu. Nada foi cobrado. Tente de novo em instantes.';

    public function __construct(string $message, public readonly bool $wasRefused = false, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => self::SCREEN_MESSAGE], 503);
    }
}
