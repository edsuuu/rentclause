<?php

declare(strict_types=1);

return [
    'disks' => [
        // Sem "serve": documento e foto só saem por rota com política.
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],
    ],
];
