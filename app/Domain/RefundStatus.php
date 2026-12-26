<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Só o estorno concluído reabre a cobrança. O pendente já ocupa o limite do que dá para devolver.
 */
enum RefundStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';
}
