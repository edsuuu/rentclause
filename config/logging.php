<?php

declare(strict_types=1);

use App\Logging\MaskedFormatter;

$daily = fn (string $name): array => [
    'driver' => 'daily',
    'path' => storage_path("logs/{$name}.log"),
    'level' => env('LOG_LEVEL', 'debug'),
    'max_files' => 30,
    'replace_placeholders' => true,
    'formatter' => MaskedFormatter::class,
];

return [
    'channels' => [
        'daily' => $daily('laravel'),
        'leases' => $daily('leases'),
        'payments' => $daily('payments'),

        // Só o MAIL_MAILER=log escreve aqui, e sem máscara: no lugar da caixa de entrada, a pessoa lê
        // o link neste arquivo. Em produção, use um servidor de e-mail.
        'mail' => [
            'driver' => 'single',
            'path' => env('MAIL_LOG_PATH', storage_path('logs/mail.log')),
            'level' => 'debug',
        ],
    ],
];
