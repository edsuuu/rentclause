<?php

declare(strict_types=1);

namespace App\Domain;

enum PropertyRegime: string
{
    case PartialCommunity = 'partial_community';
    case UniversalCommunity = 'universal_community';
    case FinalParticipation = 'final_participation';
    case MandatorySeparation = 'mandatory_separation';
    case AbsoluteSeparation = 'absolute_separation';

    public function label(): string
    {
        return match ($this) {
            self::PartialCommunity => 'Comunhão parcial de bens',
            self::UniversalCommunity => 'Comunhão universal de bens',
            self::FinalParticipation => 'Participação final nos aquestos',
            self::MandatorySeparation => 'Separação obrigatória, imposta pela lei',
            self::AbsoluteSeparation => 'Separação absoluta, escolhida em pacto',
        };
    }
}
