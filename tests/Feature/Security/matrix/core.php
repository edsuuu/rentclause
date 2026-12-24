<?php

declare(strict_types=1);

use Tests\Support\AccessWorld;

/*
 * O fio da primeira entrega. Formato explicado em AccessMatrixTest.php.
 */

$anyone = ['*' => 200];
$lease = fn (AccessWorld $world): array => ['lease' => $world->lease()->id];
$draft = fn (AccessWorld $world): array => ['lease' => $world->draft()->lease_id];
$charge = fn (AccessWorld $world): array => ['charge' => $world->charge()->id];
$receipt = fn (AccessWorld $world): array => ['receipt' => $world->receipt()->id];
$providerPayment = fn (AccessWorld $world): array => ['providerPaymentId' => $world->paymentRequest()->provider_payment_id];

return [
    'rows' => [
        'login' => ['allow' => ['guest' => 200, '*' => 302]],
        'login.store' => ['allow' => ['guest' => 302, '*' => 302]],
        'register' => ['allow' => ['guest' => 200, '*' => 302]],
        'register.store' => ['allow' => ['guest' => 302, '*' => 302]],
        'logout' => ['allow' => ['guest' => 302, '*' => 302]],
        'verification.notice' => ['allow' => ['*' => 302]],
        'verification.send' => ['allow' => ['*' => 302]],
        'verification.verify' => ['parameters' => fn (): array => ['id' => 1, 'hash' => 'sem-assinatura'], 'allow' => ['*' => 403]],
        'password.confirm' => ['allow' => $anyone],
        'password.confirm.store' => ['allow' => ['*' => 302]],
        'password.confirmation' => ['allow' => $anyone],

        'home' => ['allow' => ['*' => 302]],
        'landlord.dashboard' => ['allow' => $anyone],
        'landlord.receipts' => ['allow' => $anyone],
        'landlord.leases.create' => ['allow' => $anyone],
        'landlord.leases.show' => ['parameters' => $lease, 'allow' => ['landlord' => 200]],
        'landlord.leases.show|rascunho' => ['parameters' => $draft, 'allow' => ['landlord' => 200]],
        'landlord.leases.edit' => ['parameters' => $lease, 'allow' => []],
        'landlord.leases.edit|rascunho' => ['parameters' => $draft, 'allow' => ['landlord' => 200]],
        'tenant.dashboard' => ['allow' => $anyone],
        'tenant.receipts' => ['allow' => $anyone],
        'tenant.leases.show' => ['parameters' => $lease, 'allow' => ['tenant' => 200]],
        'tenant.leases.show|rascunho' => ['parameters' => $draft, 'allow' => []],
        'receipts.pdf' => ['parameters' => $receipt, 'allow' => ['landlord' => 200, 'tenant' => 200]],
        'documents.show' => ['parameters' => fn (AccessWorld $world): array => ['document' => $world->document()->id], 'allow' => ['landlord' => 200, 'tenant' => 200]],

        'webhooks.payments' => ['allow' => ['guest' => 401, '*' => 401]],
        'simulator.show' => ['parameters' => $providerPayment, 'allow' => ['guest' => 200, '*' => 200]],
        'simulator.pay' => ['parameters' => $providerPayment, 'allow' => ['guest' => 302, '*' => 302]],

        'api.auth.token' => ['allow' => ['guest' => 422, '*' => 422]],
        'api.me' => ['allow' => $anyone],
        'api.tenant.next-charge' => ['allow' => $anyone],
        'api.devices.index' => ['allow' => $anyone],
        'api.devices.destroy' => ['parameters' => fn (AccessWorld $world): array => ['device' => $world->device()->id], 'allow' => ['landlord' => 204]],
        'api.charges.index' => ['allow' => $anyone],
        'api.charges.show' => ['parameters' => $charge, 'allow' => ['landlord' => 200, 'tenant' => 200]],
        'api.charges.payment' => ['parameters' => $charge, 'allow' => ['tenant' => 200]],
        'api.receipts.index' => ['allow' => $anyone],
        'api.receipts.pdf' => ['parameters' => $receipt, 'allow' => ['landlord' => 200, 'tenant' => 200]],
        'api.leases.index' => ['allow' => $anyone],
        'api.leases.show' => ['parameters' => $lease, 'allow' => ['landlord' => 200, 'tenant' => 200]],
        'api.leases.show|rascunho' => ['parameters' => $draft, 'allow' => ['landlord' => 200]],
        'api.leases.pdf' => ['parameters' => $lease, 'allow' => ['landlord' => 200, 'tenant' => 200]],
        'api.leases.versions.signatures.store' => [
            'parameters' => fn (AccessWorld $world): array => ['lease' => $world->sent()->lease_id, 'number' => 1],
            'allow' => ['landlord' => 422, 'tenant' => 422],
        ],
    ],
];
