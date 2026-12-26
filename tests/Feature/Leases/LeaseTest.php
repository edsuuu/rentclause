<?php

declare(strict_types=1);

use App\Domain\ContentHash;
use App\Domain\LeaseRuleViolation;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\Document;
use App\Models\LeaseVersion;
use App\Services\Documents\ContractPdf;
use App\Services\Documents\DocumentStore;
use App\Services\Leases\ActivateLease;
use App\Services\Leases\DraftLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\SignVersion;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 10:00');
});

test('versão enviada trava, ganha hash e recusa edição pelo serviço', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->firstOrFail();
    $content = $version->content;

    expect($version->status)->toBe(LeaseVersionStatus::AwaitingSignature)
        ->and($version->content_sha256)->toBe(hash('sha256', $content))
        ->and($lease->status)->toBe(LeaseStatus::AwaitingSignature);

    $update = fn () => app(DraftLease::class)->update(
        $version, $lease->property()->firstOrFail(), $lease->tenant()->firstOrFail(), Rental::terms(['rent_cents' => 1_00]),
    );
    expect($update)->toThrow(LeaseException::class, 'não pode mais ser mudado')
        ->and(fn () => app(LockVersion::class)->lock($version))->toThrow(LeaseException::class)
        ->and($version->refresh()->content)->toBe($content);
});

test('rascunho que mudou depois da prévia não é enviado', function (): void {
    $preview = Rental::draft();
    $lease = $preview->lease()->firstOrFail();
    $current = LeaseVersion::query()->findOrFail($preview->id);
    app(DraftLease::class)->update($current, $lease->property()->firstOrFail(), $lease->tenant()->firstOrFail(), Rental::terms(['rent_cents' => 200_000]));

    expect(fn () => app(LockVersion::class)->lock($preview))->toThrow(LeaseException::class, 'mudou')
        ->and($preview->refresh()->status)->toBe(LeaseVersionStatus::Draft);
});

test('cobrança antecipada com garantia é recusada citando os artigos', function (string $guarantee): void {
    expect(fn () => Rental::draft(['billing_mode' => 'prepaid', 'guarantee_type' => $guarantee]))
        ->toThrow(function (LeaseRuleViolation $exception): void {
            expect($exception->getMessage())->toContain('20')->toContain('42')->toContain('43')->toContain('8.245');
        });
    expect(LeaseVersion::query()->count())->toBe(0);
})->with(['deposit', 'insurance']);

test('contrato não ativa com assinatura faltando', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->firstOrFail();
    Rental::sign($version, $lease->landlord()->firstOrFail());

    expect(fn () => app(ActivateLease::class)->activate($version))->toThrow(LeaseException::class, 'falta assinatura')
        ->and($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature)
        ->and($lease->charges()->count())->toBe(0)
        ->and(Document::query()->count())->toBe(0);
});

test('a última assinatura ativa, guarda o PDF com hash e trilha e gera a cobrança', function (): void {
    $lease = Rental::active();
    $version = $lease->latestVersion()->firstOrFail();
    $document = $version->document()->firstOrFail();
    $pdf = app(DocumentStore::class)->read($document);

    expect($lease->status)->toBe(LeaseStatus::Active)
        ->and($version->status)->toBe(LeaseVersionStatus::Signed)
        ->and($pdf)->toStartWith('%PDF-')
        ->and($document->sha256)->toBe(hash('sha256', $pdf))
        ->and($lease->charges()->count())->toBe(1);

    $trail = app(ContractPdf::class)->trail($version);
    expect($trail)->toHaveCount(2)
        ->and($trail[1])->toMatchArray([
            'name' => 'Locatário de Teste',
            'ip' => '203.0.113.7',
            'user_agent' => 'Navegador de teste',
            'content_sha256' => $version->content_sha256,
            'email_verified_at' => '02/01/2027 09:00:00',
            'signed_at' => '10/01/2027 10:00:00',
        ]);

    app(ActivateLease::class)->activate($version);
    expect(Document::query()->count())->toBe(1)->and($lease->charges()->count())->toBe(1);
});

test('se o PDF falha, as assinaturas ficam e a ativação pode ser repetida', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->firstOrFail();
    config(['filesystems.disks.local.root' => '/dev/null/sem-disco']);
    Storage::forgetDisk('local');

    Rental::sign($version, $lease->landlord()->firstOrFail());
    Rental::sign($version, $lease->tenant()->firstOrFail());
    expect($version->signatures()->count())->toBe(2)
        ->and($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature)
        ->and($lease->charges()->count())->toBe(0);

    Storage::fake('local');
    app()->forgetInstance(DocumentStore::class);
    app(ActivateLease::class)->activate($version->refresh());
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active)->and($lease->charges()->count())->toBe(1);
});

test('conta sem e-mail confirmado não assina', function (): void {
    $tenant = Rental::user(isVerified: false);
    $version = Rental::sent(tenant: $tenant);

    expect(fn () => Rental::sign($version, $tenant))->toThrow(LeaseException::class, 'Confirme o seu e-mail')
        ->and($version->signatures()->count())->toBe(0);
});

test('senha errada, terceiro e conteúdo adulterado não assinam', function (): void {
    $version = Rental::sent();
    $landlord = $version->lease()->firstOrFail()->landlord()->firstOrFail();

    expect(fn () => app(SignVersion::class)->sign($version, (string) $version->content_sha256, $landlord, 'errada', '203.0.113.7', ''))
        ->toThrow(LeaseException::class, 'senha')
        ->and(fn () => Rental::sign($version, Rental::user()))->toThrow(LeaseException::class);

    $tampered = str_replace('185000', '100', $version->content);
    LeaseVersion::query()->whereKey($version->id)->update(['content' => $tampered]);
    expect(ContentHash::ofJson($tampered))->not->toBe($version->content_sha256)
        ->and(fn () => Rental::sign($version->refresh(), $landlord))->toThrow(LeaseException::class, 'hash')
        ->and($version->signatures()->count())->toBe(0);
});

test('assinar duas vezes deixa uma assinatura', function (): void {
    $version = Rental::sent();
    $landlord = $version->lease()->firstOrFail()->landlord()->firstOrFail();

    expect(Rental::sign($version, $landlord)->id)->toBe(Rental::sign($version, $landlord)->id)
        ->and($version->signatures()->count())->toBe(1);
});
