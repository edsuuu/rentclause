<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\AccessWorld;
use Tests\Support\Rental;

/*
 * Imóveis, fotos, convites, senha nova e as rotas que ainda esperam tela.
 */

$anyone = ['*' => 200];
$property = fn (AccessWorld $world): array => ['property' => $world->property()->id];
$invitation = function (AccessWorld $world): array {
    $world->invitation();

    return ['token' => Rental::INVITATION_TOKEN];
};

return [
    'personas' => [
        'invited' => fn (): User => Rental::user('Convidada de Teste'),
    ],
    'rows' => [
        'password.request' => ['allow' => ['guest' => 200, '*' => 302]],
        'password.email' => ['allow' => ['guest' => 302, '*' => 302]],
        'password.reset' => ['parameters' => fn (): array => ['token' => 'qualquer'], 'allow' => ['guest' => 200, '*' => 302]],
        'password.update' => ['allow' => ['guest' => 302, '*' => 302]],

        'invitations.show' => ['parameters' => $invitation, 'allow' => ['guest' => 200, 'invited' => 200, '*' => 403]],
        'invitations.show|inexistente' => ['parameters' => fn (): array => ['token' => 'nenhum'], 'allow' => ['guest' => 410, '*' => 410]],
        'invitations.accept' => ['parameters' => $invitation, 'allow' => ['invited' => 302, '*' => 403]],

        'landlord.properties.index' => ['allow' => $anyone],
        'landlord.properties.create' => ['allow' => $anyone],
        'landlord.properties.show' => ['parameters' => $property, 'allow' => ['landlord' => 200]],
        'landlord.properties.edit' => ['parameters' => $property, 'allow' => ['landlord' => 200]],
        'landlord.properties.photo' => [
            'parameters' => fn (AccessWorld $world): array => ['property' => $world->property()->id, 'photo' => $world->photo()->id],
            'allow' => ['landlord' => 200],
        ],
        'landlord.leases.index' => ['allow' => $anyone],
        'landlord.leases.invitation' => [
            'parameters' => fn (AccessWorld $world): array => ['invitation' => $world->invitation()->id],
            'allow' => ['landlord' => 200],
        ],
        'landlord.charges' => ['allow' => $anyone],
        'landlord.inspections' => ['allow' => $anyone],
        'landlord.maintenance' => ['allow' => $anyone],
        'landlord.managers' => ['allow' => $anyone],
        'landlord.account' => ['allow' => $anyone],

        'tenant.leases.index' => ['allow' => $anyone],
        'tenant.charges' => ['allow' => $anyone],
        'tenant.inspections' => ['allow' => $anyone],
        'tenant.maintenance' => ['allow' => $anyone],
        'tenant.exit' => ['allow' => $anyone],
        'tenant.account' => ['allow' => $anyone],
    ],
];
