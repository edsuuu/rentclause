<?php

declare(strict_types=1);

use App\Domain\ContentHash;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Domain\NoticeKind;
use App\Exceptions\LeaseException;
use App\Models\Document;
use App\Models\Lease;
use App\Models\Notice;
use App\Services\Documents\ContractPdf;
use App\Services\Leases\ActivateLease;
use App\Services\Leases\CancelVersion;
use App\Services\Leases\DeclineVersion;
use App\Services\Leases\DraftAddendum;
use App\Services\Leases\DraftLease;
use App\Services\Leases\LockVersion;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 10:00');
});

test('versão cancelada não aceita assinatura, e o contrato volta a rascunho numa versão nova', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->firstOrFail();
    $landlord = $lease->landlord()->firstOrFail();
    $tenant = $lease->tenant()->firstOrFail();
    Rental::sign($version, $tenant);

    expect(fn () => app(CancelVersion::class)->cancel($version, ' ', $landlord))->toThrow(LeaseException::class, 'motivo')
        ->and(fn () => app(CancelVersion::class)->cancel($version, 'Motivo', $tenant))->toThrow(LeaseException::class, 'Só o locador');

    app(CancelVersion::class)->cancel($version, 'Valor errado', $landlord);
    expect($version->refresh()->status)->toBe(LeaseVersionStatus::Canceled)
        ->and($version->closed_reason)->toBe('Valor errado')
        ->and(fn () => Rental::sign($version, $landlord))->toThrow(LeaseException::class)
        ->and(fn () => app(ActivateLease::class)->activate($version))->toThrow(LeaseException::class);

    $draft = $lease->refresh()->latestVersion()->firstOrFail();
    expect($lease->status)->toBe(LeaseStatus::Draft)
        ->and($draft->number)->toBe(2)
        ->and($draft->status)->toBe(LeaseVersionStatus::Draft)
        ->and($draft->content_sha256)->toBeNull();

    Rental::signAll(app(LockVersion::class)->lock($draft));
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active);
});

test('locatário e fiador recusam com motivo, e o locador é avisado', function (string $role): void {
    $lease = Rental::guaranteed();
    $version = app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail());
    $person = $lease->{$role}()->firstOrFail();

    expect(fn () => app(DeclineVersion::class)->decline($version, 'Não', $lease->landlord()->firstOrFail()))->toThrow(LeaseException::class)
        ->and(fn () => app(DeclineVersion::class)->decline($version, 'Não', Rental::user()))->toThrow(LeaseException::class);

    app(DeclineVersion::class)->decline($version, 'O prazo não é o combinado', $person);
    expect($version->refresh()->status)->toBe(LeaseVersionStatus::Declined)
        ->and($version->closed_by_id)->toBe($person->id)
        ->and(fn () => Rental::sign($version, $person))->toThrow(LeaseException::class)
        ->and(Notice::query()->where('kind', NoticeKind::VersionDeclined)->sole()->user_id)->toBe($lease->landlord_id);
})->with(['tenant', 'guarantor']);

test('depois de todos assinarem, ninguém cancela nem recusa', function (): void {
    $lease = Rental::active();
    $version = $lease->latestVersion()->firstOrFail();

    expect(fn () => app(CancelVersion::class)->cancel($version, 'Tarde', $lease->landlord()->firstOrFail()))->toThrow(LeaseException::class)
        ->and(fn () => app(DeclineVersion::class)->decline($version, 'Tarde', $lease->tenant()->firstOrFail()))->toThrow(LeaseException::class);
});

test('o mesmo imóvel não tem dois contratos em período que se cruza', function (string $startsOn, string $endsOn, bool $isFree): void {
    $lease = Rental::active();
    $property = $lease->property()->firstOrFail();
    $second = app(DraftLease::class)->create($property, Rental::user(), Rental::terms(['starts_on' => $startsOn, 'ends_on' => $endsOn]));

    $isFree
        ? expect(app(LockVersion::class)->lock($second)->status)->toBe(LeaseVersionStatus::AwaitingSignature)
        : expect(fn () => app(LockVersion::class)->lock($second))->toThrow(LeaseException::class, 'período');
})->with([
    'dentro' => ['2028-01-01', '2028-12-31', false],
    'um dia em comum' => ['2029-06-30', '2030-06-30', false],
    'começa no dia seguinte' => ['2029-07-01', '2030-06-30', true],
]);

test('o cruzamento é conferido de novo na ativação', function (): void {
    $sent = Rental::sent();
    $lease = $sent->lease()->firstOrFail();
    $other = Rental::active();
    // Só um defeito ou uma mudança direta no banco chega aqui: o envio já teria recusado.
    Lease::query()->whereKey($other->id)->update(['property_id' => $lease->property_id]);

    foreach ([$lease->landlord()->firstOrFail(), $lease->tenant()->firstOrFail()] as $user) {
        Rental::sign($sent, $user);
    }

    expect($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature)
        ->and(fn () => app(ActivateLease::class)->activate($sent))->toThrow(LeaseException::class, 'período')
        ->and($lease->charges()->count())->toBe(0);
});

test('contrato que passou do prazo continua ocupando o imóvel', function (): void {
    $lease = Rental::active(['ends_on' => '2027-12-31']);
    BusinessClock::fix('2028-03-10 10:00');
    expect($lease->isIndefinite())->toBeTrue()->and($lease->statusLabel())->toContain('prazo indeterminado');

    $second = app(DraftLease::class)->create($lease->property()->firstOrFail(), Rental::user(), Rental::terms(['starts_on' => '2028-04-01', 'ends_on' => '2030-09-30']));
    expect(fn () => app(LockVersion::class)->lock($second))->toThrow(LeaseException::class, 'prazo indeterminado');
});

test('aditivo é versão nova assinada, renova o prazo e não altera o hash do original', function (): void {
    $lease = Rental::active();
    $original = $lease->latestVersion()->firstOrFail();
    $sha256 = $original->content_sha256;
    $before = $original->content;

    $addendum = app(DraftAddendum::class)->create($lease, [
        'ends_on' => '2031-12-31',
        'amounts' => ['starts_on' => '2027-03-01', 'rent_cents' => 200_000, 'condo_fee_cents' => 30_000, 'property_tax_cents' => 0, 'discount_cents' => 0],
        'other' => 'O locatário pode ter um gato.',
    ]);
    expect($addendum->number)->toBe(2)
        ->and($addendum->contract()['original']['content_sha256'])->toBe($sha256)
        ->and(fn () => app(DraftAddendum::class)->create($lease, ['other' => 'Mais um']))->toThrow(LeaseException::class, 'aditivo em aberto');

    app(LockVersion::class)->lock($addendum);
    expect($lease->refresh()->ends_on->toDateString())->toBe('2029-06-30');

    Rental::signAll($addendum);
    $lease->refresh();
    expect($addendum->refresh()->status)->toBe(LeaseVersionStatus::Signed)
        ->and($lease->ends_on->toDateString())->toBe('2031-12-31')
        ->and($lease->terms()->pluck('rent_cents')->all())->toBe([185_000, 200_000])
        ->and($original->refresh()->content_sha256)->toBe($sha256)
        ->and($original->content)->toBe($before)
        ->and(ContentHash::ofJson($original->content))->toBe($sha256)
        ->and($lease->latestVersion()->firstOrFail()->id)->toBe($original->id)
        ->and(Document::query()->where('lease_id', $lease->id)->pluck('kind')->all())->toBe(['contract', 'addendum']);

    BusinessClock::fix('2027-04-02 09:00');
    $this->artisan('charges:generate')->assertSuccessful();
    expect($lease->charges()->where('competence', '2027-02')->sole()->total_cents)->toBe(185_000)
        ->and($lease->charges()->where('competence', '2027-03')->sole()->total_cents)->toBe(230_000);
});

test('aditivo vazio, que encurta o prazo ou começa no passado é recusado', function (array $changes, string $message): void {
    $lease = Rental::active();

    expect(fn () => app(DraftAddendum::class)->create($lease, $changes))->toThrow(LeaseException::class, $message);
})->with([
    'vazio' => [[], 'o que muda'],
    'fim igual ao atual' => [['ends_on' => '2029-06-30'], 'depois do fim atual'],
    'valor de ontem' => [['amounts' => ['starts_on' => '2027-01-09', 'rent_cents' => 1, 'condo_fee_cents' => 0, 'property_tax_cents' => 0, 'discount_cents' => 0]], 'hoje ou depois'],
    'desconto maior que tudo' => [['amounts' => ['starts_on' => '2027-02-01', 'rent_cents' => 100, 'condo_fee_cents' => 0, 'property_tax_cents' => 0, 'discount_cents' => 100]], 'desconto'],
]);

test('aditivo que invade o contrato seguinte do imóvel é recusado no envio', function (): void {
    $lease = Rental::active();
    app(LockVersion::class)->lock(app(DraftLease::class)->create($lease->property()->firstOrFail(), Rental::user(), Rental::terms(['starts_on' => '2029-07-01', 'ends_on' => '2030-06-30'])));
    $addendum = app(DraftAddendum::class)->create($lease, ['ends_on' => '2029-07-01']);

    expect(fn () => app(LockVersion::class)->lock($addendum))->toThrow(LeaseException::class, 'período');

    app(CancelVersion::class)->cancel($addendum, 'Imóvel já alugado depois', $lease->landlord()->firstOrFail());
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active)
        ->and($addendum->refresh()->status)->toBe(LeaseVersionStatus::Canceled);
});

test('o PDF sai com os mesmos bytes nas duas vezes e com o texto da prévia', function (): void {
    $lease = Rental::active(['exit_fine_rents' => 3, 'adjustment_index' => 'ipca', 'fine_basis_points' => 200]);
    $version = $lease->latestVersion()->firstOrFail();
    $download = fn (): string => (string) $this->actingAs($lease->tenant()->firstOrFail())->get(route('documents.show', $version->document_id))->assertOk()->getContent();
    $first = $download();

    expect($first)->toStartWith('%PDF-')->and($download())->toBe($first)
        ->and(hash('sha256', $first))->toBe($version->document()->firstOrFail()->sha256);

    $screen = view(ContractPdf::view($version), ['contract' => $version->contract()])->render();
    $paper = view('pdf.contract', ['view' => ContractPdf::view($version), 'version' => $version, 'contract' => $version->contract(), 'signatures' => []])->render();
    expect($paper)->toContain($screen);
    foreach ($version->contract()['clauses'] as $clause) {
        expect($screen)->toContain(e($clause['text']));
    }
    expect($screen)->toContain('advogado')->toContain('2.200-2');
});

test('contracts:verify passa no contrato são e acusa arquivo, conteúdo e assinatura trocados', function (Closure $tamper): void {
    $lease = Rental::active();
    $this->artisan('contracts:verify', ['lease' => $lease->id])->expectsOutputToContain('todas certas')->assertSuccessful();

    $tamper($lease);
    $this->artisan('contracts:verify', ['lease' => $lease->id])->expectsOutputToContain('FALHA')->assertFailed();
})->with([
    'arquivo' => function (Lease $lease): void {
        $document = Document::query()->where('lease_id', $lease->id)->sole();
        Storage::disk('local')->put($document->path, '%PDF- outro arquivo');
    },
    'conteúdo' => function (Lease $lease): void {
        $version = $lease->latestVersion()->firstOrFail();
        $version->newQuery()->whereKey($version->id)->update(['content' => str_replace('185000', '185001', $version->content)]);
    },
    'assinatura' => function (Lease $lease): void {
        $lease->latestVersion()->firstOrFail()->signatures()->first()?->newQuery()->update(['content_sha256' => str_repeat('0', 64)]);
    },
]);

test('contracts:verify não aprova contrato que não existe nem rascunho', function (): void {
    $this->artisan('contracts:verify', ['lease' => 999])->assertFailed();
    $this->artisan('contracts:verify', ['lease' => Rental::draft()->lease_id])->expectsOutputToContain('ainda não foi enviado')->assertFailed();
});

test('nenhum texto promete validade garantida', function (): void {
    $files = [base_path('README.md'), ...array_map(strval(...), iterator_to_array(Finder::create()->files()->in([app_path(), resource_path('views'), resource_path('js')]), false))];
    foreach ($files as $file) {
        expect(mb_strtolower((string) file_get_contents($file)))->not->toContain('validade garantida');
    }
});
