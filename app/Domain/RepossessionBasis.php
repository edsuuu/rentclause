<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Em que artigo da Lei 8.245/1991 o locador se apoia para retomar o imóvel depois do prazo. O sistema guarda a
 * declaração e não a julga.
 */
enum RepossessionBasis: string
{
    case FreeTermination = '46-2';
    case ContractBroken = '47-i';
    case EmploymentEnded = '47-ii';
    case OwnUse = '47-iii';
    case Construction = '47-iv';
    case FiveYears = '47-v';

    public function label(): string
    {
        return match ($this) {
            self::FreeTermination => 'Art. 46, § 2º: contrato de 30 meses ou mais, com 30 dias para desocupar',
            self::ContractBroken => 'Art. 47, I: acordo, infração, falta de pagamento ou reparo urgente',
            self::EmploymentEnded => 'Art. 47, II: fim do contrato de trabalho ligado à moradia',
            self::OwnUse => 'Art. 47, III: uso próprio, do cônjuge, de pais ou de filhos',
            self::Construction => 'Art. 47, IV: demolição ou obra aprovada',
            self::FiveYears => 'Art. 47, V: mais de cinco anos seguidos de locação',
        };
    }
}
