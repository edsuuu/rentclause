<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\Property;
use App\Support\BusinessClock;

/**
 * Um imóvel, um contrato por vez.
 */
final class PropertyCalendar
{
    /**
     * Chamado como primeiro passo de uma transação: o UPDATE no imóvel enfileira os envios e as ativações dele nos
     * três bancos. Período não cabe em chave única.
     *
     * @throws LeaseException
     */
    public function assertFree(Lease $lease, string $startsOn, string $endsOn): void
    {
        Property::query()->whereKey($lease->property_id)->update(['updated_at' => BusinessClock::now()]);

        $other = Lease::query()->occupying($lease->property_id, $startsOn, $endsOn)->whereKeyNot($lease->id)->first();
        if (is_null($other)) {
            return;
        }

        throw new LeaseException($other->isIndefinite()
            ? "Este imóvel tem um contrato ativo por prazo indeterminado, desde {$other->starts_on->format('d/m/Y')}. Encerre aquele antes."
            : "Este imóvel já tem um contrato de {$other->starts_on->format('d/m/Y')} a {$other->ends_on->format('d/m/Y')}, e os períodos se cruzam.");
    }
}
