<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\ContentHash;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use JsonException;

final class LockVersion
{
    public function __construct(private readonly PropertyCalendar $propertyCalendar) {}

    /**
     * Trava o conteúdo e grava o SHA-256 que as partes vão assinar. O UPDATE leva o conteúdo na
     * condição: se o rascunho mudou depois de a pessoa ver a prévia, nada é enviado.
     *
     * @throws LeaseException
     * @throws JsonException
     */
    public function lock(LeaseVersion $version): LeaseVersion
    {
        $lease = $version->lease()->firstOrFail();
        $content = $version->contract();
        $endsOn = $content['ends_on'] ?? $content['changes']['ends_on'] ?? null;

        DB::transaction(function () use ($version, $lease, $endsOn): void {
            if (! is_null($endsOn)) {
                $this->propertyCalendar->assertFree($lease, $lease->starts_on->toDateString(), $endsOn);
            }

            $lease = Lease::claim($lease->id);
            if ($version->kind === LeaseVersionKind::Contract) {
                $this->assertGuarantor($lease);
            }

            $affectedRows = LeaseVersion::query()
                ->whereKey($version->id)
                ->where('status', LeaseVersionStatus::Draft)
                ->where('content', $version->content)
                ->update([
                    'status' => LeaseVersionStatus::AwaitingSignature,
                    'content_sha256' => ContentHash::ofJson($version->content),
                    'locked_at' => BusinessClock::now(),
                ]);

            if ($affectedRows === 0) {
                throw new LeaseException('Este contrato mudou ou já foi enviado. Abra de novo e confira.');
            }

            if ($version->kind === LeaseVersionKind::Contract) {
                $lease->update(['status' => LeaseStatus::AwaitingSignature]);
            }
        }, 3);

        return $version->refresh();
    }

    /**
     * Com fiança, o contrato só sai com o fiador e o que ele declarou. Fora da separação absoluta, ou o cônjuge
     * assina, ou o contrato diz que falta a autorização.
     *
     * @throws LeaseException
     */
    private function assertGuarantor(Lease $lease): void
    {
        if ($lease->guarantee_type !== GuaranteeType::Guarantor) {
            return;
        }

        if (is_null($lease->guarantor_id)) {
            throw new LeaseException('Falta o fiador aceitar o convite.');
        }

        if (is_null($lease->guarantor_marital_status)) {
            throw new LeaseException('Falta o fiador declarar o estado civil.');
        }

        $isMissingSpouse = is_null($lease->guarantor_spouse_id) && ! $lease->is_spouse_waived;
        if ($isMissingSpouse && LeaseRules::needsSpouse($lease->guarantor_marital_status, $lease->guarantor_property_regime)) {
            throw new LeaseException('A fiança de quem é casado precisa da autorização do cônjuge (Código Civil, art. 1.647, III). Convide o cônjuge ou siga com a falta escrita no contrato.');
        }
    }
}
