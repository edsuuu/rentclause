<?php

declare(strict_types=1);

return [
    // Endereço do servidor que recebe a internet e repassa para cá, se houver. Sem ele, o limite de tentativas e o
    // IP gravado na assinatura seriam os desse servidor, e não os da pessoa.
    'proxies' => env('TRUSTED_PROXIES'),
];
