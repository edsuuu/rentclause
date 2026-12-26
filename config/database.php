<?php

declare(strict_types=1);

use Pdo\Mysql;

return [
    'default' => env('DB_CONNECTION', 'sqlite'),

    'connections' => [
        // WAL, espera e BEGIN IMMEDIATE: sem isso, quem lê e depois escreve na mesma transação recebe
        // "database is locked" quando outro processo escreve no meio.
        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => (int) env('DB_BUSY_TIMEOUT', 5000),
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'IMMEDIATE',
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'rentclause'),
            'username' => env('DB_USERNAME', 'rentclause'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'rentclause'),
            'username' => env('DB_USERNAME', 'rentclause'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,

            // Conta a linha encontrada, como o SQLite e o PostgreSQL. Sem isso, um UPDATE condicional que
            // regrava o mesmo valor devolve zero e parece ter perdido a corrida.
            'options' => extension_loaded('pdo_mysql') ? [Mysql::ATTR_FOUND_ROWS => true] : [],
        ],
    ],
];
