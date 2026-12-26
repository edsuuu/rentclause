<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\LeaseStatus;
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
     * Quando as duas partes assinam juntas, só quem passa do UPDATE grava o PDF e gera a cobrança.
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

        DB::transaction(function () use ($version, $pdf): void {
            $affectedRows = LeaseVersion::query()
                ->whereKey($version->id)
                ->where('status', LeaseVersionStatus::AwaitingSignature)
                ->update(['status' => LeaseVersionStatus::Signed]);

            if ($affectedRows === 0) {
                return;
            }

            $lease = Lease::query()->findOrFail($version->lease_id);
            $document = $this->documentStore->put($lease, 'contract', $pdf);
            LeaseVersion::query()->whereKey($version->id)->update(['document_id' => $document->id]);

            $content = $version->contract();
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

        Log::channel('leases')->info('[INFO] contrato ativo', ['lease_version_id' => $version->id]);
    }
}
