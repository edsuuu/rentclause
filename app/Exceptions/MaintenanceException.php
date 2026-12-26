<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;

/**
 * A mensagem é escrita para quem usa e vai direto para a tela.
 */
final class MaintenanceException extends DomainException implements ShouldntReport {}
