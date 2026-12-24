<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Charge
 */
final class ChargeResource extends JsonResource
{
    public const array RELATIONS = ['lease.property', 'items', 'payments.receipt'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lease_id' => $this->lease_id,
            'role' => $this->lease?->landlord_id === $request->user()?->id ? 'landlord' : 'tenant',
            'property_name' => $this->lease?->property?->name,
            'competence' => $this->competence,
            'competence_label' => $this->competenceLabel(),
            'due_on' => $this->due_on->toDateString(),
            'status' => $this->status->value,
            'is_overdue' => $this->isOverdue(),
            'total_cents' => $this->total_cents,
            'items' => $this->items->map(fn (ChargeItem $item): array => [
                'kind' => $item->kind->value,
                'description' => $item->description,
                'amount_cents' => $item->amount_cents,
            ])->all(),
            'payments' => $this->payments->map(fn (Payment $payment): array => [
                'amount_cents' => $payment->amount_cents,
                'paid_at' => $payment->paid_at->toIso8601ZuluString(),
                'receipt_id' => $payment->receipt?->id,
            ])->all(),
        ];
    }
}
