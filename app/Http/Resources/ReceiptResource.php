<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Receipt
 */
final class ReceiptResource extends JsonResource
{
    public const array RELATIONS = ['payment.charge.lease.property'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $charge = $this->payment?->charge;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'charge_id' => $charge?->id,
            'property_name' => $charge?->lease?->property?->name,
            'competence' => $charge?->competence,
            'competence_label' => $charge?->competenceLabel(),
            'amount_cents' => $this->payment?->amount_cents,
            'issued_at' => $this->issued_at->toIso8601ZuluString(),
        ];
    }
}
