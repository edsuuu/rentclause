<?php

declare(strict_types=1);

return [
    'disks' => [
        // Sem "serve": documento e foto só saem por rota com política.
        'local' => [
            'driver' => 'local',
            'root' => env('DOCUMENTS_PATH', storage_path('app/private')),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        // O Livewire usa este nome para o envio de arquivo quando o ambiente é "testing", como no teste de navegador.
        'tmp-for-tests' => [
            'driver' => 'local',
            'root' => env('DOCUMENTS_PATH', storage_path('app/private')).'/tmp-for-tests',
        ],
    ],
];
