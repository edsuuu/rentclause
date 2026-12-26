<?php

declare(strict_types=1);

use Tests\Support\AccessWorld;

/*
 * A cobrança aberta nas duas áreas e a conta de recebimento, que cada um vê só a própria.
 */

$charge = fn (AccessWorld $world): array => ['charge' => $world->charge()->id];

return [
    'rows' => [
        'landlord.charges.show' => ['parameters' => $charge, 'allow' => ['landlord' => 200, 'manager-finances' => 200]],
        'landlord.payment-account' => ['allow' => ['*' => 200]],
        'tenant.charges.show' => ['parameters' => $charge, 'allow' => ['tenant' => 200]],
    ],
];
