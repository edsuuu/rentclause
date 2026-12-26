<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseTerm;
use App\Models\LeaseVersion;
use App\Services\Billing\GenerateCharges;
use App\Services\Documents\ContractPdf;
use App\Services\Documents\DocumentStore;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;

final class ActivateLease
{
    public function __construct(
        private readonly ContractPdf $contractPdf,
        private readonly DocumentStore $documentStore,
        private readonly GenerateCharges $generateCharges,
        private readonly PropertyCalendar $propertyCalendar,
    ) {}

    /**
     * @throws JsonException
     */
    public function hasAllSignatures(LeaseVersion $version): bool
    {
        $signedBy = $version->signatures()->pluck('user_id')->all();

        return empty(array_diff(array_keys($version->signatories()), $signedBy));
    }

    /**
     * Quando as partes assinam juntas, só quem passa do UPDATE grava o PDF e gera a cobrança.
     * Chamar de novo depois de ativo não faz nada.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function activate(LeaseVersion $version): void
    {
        if (! $this->hasAllSignatures($version)) {
            throw new LeaseException('Ainda falta assinatura neste contrato.');
        }

        $pdf = $this->contractPdf->render($version);
        $content = $version->contract();
        $lease = $version->lease()->firstOrFail();
        $endsOn = $content['ends_on'] ?? $content['changes']['ends_on'] ?? null;

        DB::transaction(function () use ($version, $pdf, $content, $lease, $endsOn): void {
            if (! is_null($endsOn)) {
                $this->propertyCalendar->assertFree($lease, $lease->starts_on->toDateString(), $endsOn);
            }

            $affectedRows = LeaseVersion::query()
                ->whereKey($version->id)
                ->where('status', LeaseVersionStatus::AwaitingSignature)
                ->update(['status' => LeaseVersionStatus::Signed]);

            if ($affectedRows === 0) {
                return;
            }

            $lease = Lease::claim($lease->id);
            $document = $this->documentStore->put($lease, $version->kind->value, $pdf);
            LeaseVersion::query()->whereKey($version->id)->update(['document_id' => $document->id]);

            if ($version->kind === LeaseVersionKind::Addendum) {
                $this->applyAddendum($lease, $content['changes']);

                return;
            }

            LeaseTerm::query()->create([
                'lease_id' => $lease->id,
                'starts_on' => $content['starts_on'],
                'rent_cents' => $content['rent_cents'],
                'condo_fee_cents' => $content['condo_fee_cents'],
                'property_tax_cents' => $content['property_tax_cents'],
                'discount_cents' => $content['discount_cents'],
                'fine_basis_points' => $content['fine_basis_points'] ?? 0,
                'monthly_interest_basis_points' => $content['monthly_interest_basis_points'] ?? 0,
            ]);

            $lease->update(['status' => LeaseStatus::Active, 'activated_at' => BusinessClock::now()]);
            $this->generateCharges->forLease($lease);
        }, 3);

        Log::channel('leases')->info('[INFO] versão assinada por todos', ['lease_version_id' => $version->id]);
    }

    /**
     * O original não é tocado: muda o fim do contrato e nasce a linha de valores, que leva junto a multa e os
     * juros de antes. Na mesma data de um reajuste, vale o que as partes assinaram depois.
     *
     * @param  array{ends_on?: string, amounts?: array{starts_on: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}}  $changes
     */
    private function applyAddendum(Lease $lease, array $changes): void
    {
        if (isset($changes['ends_on'])) {
            $lease->update(['ends_on' => $changes['ends_on']]);
        }

        if (! isset($changes['amounts'])) {
            return;
        }

        $current = $lease->terms()->reorder('starts_on', 'desc')->firstOrFail();
        $sameDay = $lease->terms()->whereDate('starts_on', $changes['amounts']['starts_on'])->first() ?? new LeaseTerm(['lease_id' => $lease->id]);
        $sameDay->fill([
            ...$changes['amounts'],
            'fine_basis_points' => $current->fine_basis_points,
            'monthly_interest_basis_points' => $current->monthly_interest_basis_points,
        ])->save();
    }
}
