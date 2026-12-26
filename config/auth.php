<?php

declare(strict_types=1);

return [
    'passwords' => [
        // O pedido de senha nova mora no cache: vale uma hora e não precisa de tabela.
        'users' => [
            'driver' => 'cache',
            'provider' => 'users',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],
];
