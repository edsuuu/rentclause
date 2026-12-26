<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Pelo provedor, ou devolvido por fora e só registrado aqui.
 */
enum RefundMethod: string
{
    case Provider = 'provider';
    case Manual = 'manual';
}
