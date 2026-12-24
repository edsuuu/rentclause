<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'views' => true,
    'home' => '/',
    'lowercase_usernames' => true,
    'limiters' => [
        'login' => 'login',
    ],
    'paths' => [
        'login' => '/entrar',
        'logout' => '/sair',
        'register' => '/criar-conta',
        'verification' => [
            'notice' => '/confirmar-email',
            'verify' => '/confirmar-email/{id}/{hash}',
            'send' => '/confirmar-email/enviar',
        ],
    ],
    'features' => [
        Features::registration(),
        Features::emailVerification(),
    ],
];
