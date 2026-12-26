<?php

declare(strict_types=1);

use App\Domain\LeaseRuleViolation;
use App\Domain\NoticeKind;
use App\Exceptions\LeaseException;
use App\Mail\LeaseNoticeMail;
use App\Models\Document;
use App\Models\Lease;
use App\Models\Notice;
use App\Services\Documents\DocumentStore;
use App\Services\Leases\ApplyAdjustment;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    BusinessClock::fix('2027-01-10 10:00');
});

function adjust(Lease $lease, int $basisPoints, string $startsOn): int
{
    return app(ApplyAdjustment::class)->apply($lease, $basisPoints, CarbonImmutable::parse($startsOn), $lease->landlord()->firstOrFail())->rent_cents;
}

test('reajuste aos 11 meses e 29 dias é recusado e aos 12 meses entra, com termo e aviso', function (): void {
    $lease = Rental::active(['starts_on' => '2027-01-15', 'ends_on' => '2029-07-14', 'adjustment_index' => 'ipca']);
    BusinessClock::fix('2028-01-05 10:00');

    expect(fn () => adjust($lease, 483, '2028-01-14'))->toThrow(LeaseRuleViolation::class, 'Lei 10.192/2001')
        ->and($lease->terms()->count())->toBe(1)
        ->and(adjust($lease, 483, '2028-01-15'))->toBe(193_936);

    $term = $lease->terms()->get()->last();
    $document = Document::query()->where('kind', 'adjustment')->sole();
    expect($term->adjustment_basis_points)->toBe(483)
        ->and($term->document_id)->toBe($document->id)
        ->and(app(DocumentStore::class)->read($document))->toStartWith('%PDF-')
        ->and(Notice::query()->where('kind', NoticeKind::RentAdjusted)->sole()->user_id)->toBe($lease->tenant_id)
        ->and($lease->refresh()->rentChangedOn()->toDateString())->toBe('2028-01-15')
        ->and(fn () => adjust($lease, 100, '2028-06-01'))->toThrow(LeaseRuleViolation::class);
});

test('índice negativo mantém o aluguel só quando a cláusula diz', function (bool $keeps, int $expectedCents): void {
    $lease = Rental::active(['adjustment_index' => 'igp-m', 'keeps_rent_on_negative_index' => $keeps]);
    BusinessClock::fix('2027-12-20 10:00');

    expect(adjust($lease, -250, '2028-01-01'))->toBe($expectedCents);
})->with([[true, 185_000], [false, 180_375]]);

test('contrato sem índice, data passada e percentual absurdo são recusados', function (): void {
    $withoutIndex = Rental::active();
    $lease = Rental::active(['adjustment_index' => 'inpc']);
    BusinessClock::fix('2028-02-10 10:00');

    expect(fn () => adjust($withoutIndex, 400, '2028-03-01'))->toThrow(LeaseException::class, 'aditivo')
        ->and(fn () => adjust($lease, 400, '2028-02-09'))->toThrow(LeaseException::class, 'hoje ou depois')
        ->and(fn () => adjust($lease, 10_001, '2028-03-01'))->toThrow(LeaseException::class, 'percentual');
});

test('o valor reajustado entra na cobrança do mês em que começa', function (): void {
    $lease = Rental::active(['adjustment_index' => 'ipca']);
    BusinessClock::fix('2027-12-20 10:00');
    adjust($lease, 1_000, '2028-01-01');
    BusinessClock::fix('2028-01-05 10:00');
    $this->artisan('charges:generate')->assertSuccessful();

    expect($lease->charges()->where('competence', '2027-12')->sole()->total_cents)->toBe(185_000)
        ->and($lease->charges()->where('competence', '2028-01')->sole()->total_cents)->toBe(203_500);
});

test('o aviso de reajuste entra 30 dias antes, uma vez por ano, pela chave', function (): void {
    $lease = Rental::active(['adjustment_index' => 'ipca']);
    Rental::active();
    $keys = fn (): array => Notice::query()->where('kind', NoticeKind::AdjustmentDue)->orderBy('id')->pluck('dedupe_key')->all();

    BusinessClock::fix('2027-12-01 10:00');
    $this->artisan('leases:deadlines')->assertSuccessful();
    expect($keys())->toBe([]);

    foreach (['2027-12-02 10:00', '2027-12-15 10:00', '2028-01-01 10:00', '2028-05-01 10:00'] as $moment) {
        BusinessClock::fix($moment);
        $this->artisan('leases:deadlines')->assertSuccessful();
    }
    expect($keys())->toBe(["lease:{$lease->id}:adjustment:2028"]);

    BusinessClock::fix('2028-12-02 10:00');
    $this->artisan('leases:deadlines')->assertSuccessful();
    expect($keys())->toBe(["lease:{$lease->id}:adjustment:2028", "lease:{$lease->id}:adjustment:2029"]);

    $this->artisan('notices:send')->assertSuccessful();
    Mail::assertSent(LeaseNoticeMail::class, fn (LeaseNoticeMail $mail): bool => $mail->hasTo($lease->landlord()->firstOrFail()->email) && str_contains($mail->envelope()->subject ?? '', 'Reajuste do aluguel'));
});
