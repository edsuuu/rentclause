<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Como o provedor simulado entrega os avisos de um pagamento.
 */
enum FakeNoticeMode: string
{
    case Normal = 'normal';

    /** Paga e derruba o aviso: só a conciliação acha. */
    case Dropped = 'dropped';

    /** O aviso de criação chega depois do de pagamento. */
    case OutOfOrder = 'out-of-order';
}
