<?php

declare(strict_types=1);

use App\Domain\EndReason;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SignatoryRole;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\DraftAddendum;
use App\Services\Leases\EndLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\ManageGuarantor;
use App\Support\BusinessClock;
use Tests\Support\AccessWorld;
use Tests\Support\Rental;

/*
 * Aditivo, reajuste, encerramento, acerto e a área do fiador. O fiador lê o contrato que garante e não alcança
 * cobrança, recibo, termo de reajuste nem acerto.
 */

$lease = fn (AccessWorld $world): array => ['lease' => $world->lease()->id];
$draft = fn (AccessWorld $world): array => ['lease' => $world->draft()->lease_id];

$guaranteedDraft = function (AccessWorld $world): Lease {
    $lease = Rental::draft(['guarantee_type' => 'guarantor'], $world->person('landlord'), $world->person('tenant'))->lease()->firstOrFail();

    return app(ManageGuarantor::class)->join($lease, SignatoryRole::Guarantor, $world->person('guarantor'));
};
$guaranteed = function (AccessWorld $world) use ($guaranteedDraft): Lease {
    $lease = $guaranteedDraft($world);
    app(ManageGuarantor::class)->waiveSpouse(app(ManageGuarantor::class)->declare($lease, MaritalStatus::Married, PropertyRegime::PartialCommunity, $world->person('guarantor')));
    Rental::signAll(app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail()));

    return $lease->refresh();
};
$guaranteedLease = fn (AccessWorld $world): array => ['lease' => $guaranteed($world)->id];
$document = fn (AccessWorld $world): array => ['document' => $guaranteed($world)->latestVersion()->firstOrFail()->document_id];

$ended = fn (AccessWorld $world): array => ['lease' => app(EndLease::class)->end($world->lease(), EndReason::MutualAgreement, BusinessClock::today(), $world->person('landlord'))->id];
$addendum = function (AccessWorld $world, bool $isSent): array {
    $version = app(DraftAddendum::class)->create($world->lease(), ['other' => 'Pode ter gato.']);
    if ($isSent) {
        app(LockVersion::class)->lock($version);
    }

    return ['lease' => $version->lease_id, 'number' => $version->number];
};
$sentAddendum = fn (AccessWorld $world): array => $addendum($world, true);
$draftAddendum = fn (AccessWorld $world): array => $addendum($world, false);

return [
    'personas' => [
        'guarantor' => fn (): User => Rental::user('Fiador de Teste'),
    ],
    'rows' => [
        'landlord.leases.version' => ['parameters' => $sentAddendum, 'allow' => ['landlord' => 200]],
        'landlord.leases.version|rascunho' => ['parameters' => $draftAddendum, 'allow' => ['landlord' => 200]],
        'landlord.leases.version|inexistente' => ['parameters' => fn (AccessWorld $world): array => ['lease' => $world->lease()->id, 'number' => 99], 'allow' => []],
        'landlord.leases.addendum' => ['parameters' => $lease, 'allow' => ['landlord' => 200]],
        'landlord.leases.addendum|rascunho' => ['parameters' => $draft, 'allow' => []],
        'landlord.leases.adjust' => ['parameters' => $lease, 'allow' => ['landlord' => 200]],
        'landlord.leases.adjust|encerrado' => ['parameters' => $ended, 'allow' => []],
        'landlord.leases.end' => ['parameters' => $lease, 'allow' => ['landlord' => 200]],
        'landlord.leases.end|encerrado' => ['parameters' => $ended, 'allow' => []],
        'landlord.leases.settlement' => ['parameters' => $ended, 'allow' => ['landlord' => 200]],
        'landlord.leases.settlement|ativo' => ['parameters' => $lease, 'allow' => []],
        'landlord.leases.show|com fiador' => ['parameters' => $guaranteedLease, 'allow' => ['landlord' => 200]],

        'tenant.leases.version' => ['parameters' => $sentAddendum, 'allow' => ['tenant' => 200]],
        'tenant.leases.version|rascunho' => ['parameters' => $draftAddendum, 'allow' => []],
        'tenant.leases.settlement' => ['parameters' => $ended, 'allow' => ['tenant' => 200]],
        'tenant.leases.settlement|ativo' => ['parameters' => $lease, 'allow' => []],
        'tenant.leases.show|com fiador' => ['parameters' => $guaranteedLease, 'allow' => ['tenant' => 200]],

        'guarantor.leases.index' => ['allow' => ['*' => 200]],
        'guarantor.leases.show' => ['parameters' => $guaranteedLease, 'allow' => ['guarantor' => 200]],
        'guarantor.leases.show|rascunho' => ['parameters' => fn (AccessWorld $world): array => ['lease' => $guaranteedDraft($world)->id], 'allow' => ['guarantor' => 200]],
        'guarantor.leases.show|sem fiador' => ['parameters' => $lease, 'allow' => []],
        'guarantor.leases.version' => ['parameters' => fn (AccessWorld $world): array => ['lease' => $guaranteed($world)->id, 'number' => 1], 'allow' => ['guarantor' => 200]],

        'documents.show|contrato com fiador' => ['parameters' => $document, 'allow' => ['landlord' => 200, 'tenant' => 200, 'guarantor' => 200]],
        'receipts.pdf|com fiador' => [
            'parameters' => fn (AccessWorld $world): array => ['receipt' => Rental::pay($guaranteed($world)->charges()->firstOrFail())->id],
            'allow' => ['landlord' => 200, 'tenant' => 200],
        ],
        'api.leases.show|com fiador' => ['parameters' => $guaranteedLease, 'allow' => ['landlord' => 200, 'tenant' => 200]],
    ],
];
