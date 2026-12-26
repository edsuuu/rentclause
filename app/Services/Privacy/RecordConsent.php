<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Models\Consent;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;

/**
 * O aceite do aviso de privacidade. Cada versão do texto pede um aceite, e o antigo fica guardado.
 */
final class RecordConsent
{
    public static function currentVersion(): string
    {
        return (string) config('rentclause.privacy.text_version');
    }

    /**
     * A versão é o dia em que o texto mudou.
     */
    public static function label(string $textVersion): string
    {
        return CarbonImmutable::parse($textVersion)->format('d/m/Y');
    }

    public function accept(User $user): Consent
    {
        return Consent::query()->firstOrCreate(
            ['user_id' => $user->id, 'text_version' => self::currentVersion()],
            ['accepted_at' => BusinessClock::now()],
        );
    }
}
