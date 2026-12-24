<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * A mensagem é escrita para quem usa e vai direto para a tela.
 */
final class PaymentException extends DomainException implements ShouldntReport
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
