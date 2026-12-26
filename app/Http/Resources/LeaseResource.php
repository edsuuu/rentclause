<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Lease;
use App\Models\Signature;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use JsonException;

/**
 * @mixin Lease
 */
final class LeaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function toArray(Request $request): array
    {
        $version = $this->latestVersion;
        $contract = $version?->contract();

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'role' => $this->landlord_id === $request->user()?->id ? 'landlord' : 'tenant',
            'property' => $contract['property'] ?? null,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'due_day' => $this->due_day,
            'billing_mode' => $this->billing_mode->value,
            'guarantee_type' => $this->guarantee_type->value,
            'rent_cents' => $this->termOn(BusinessClock::today())->rent_cents ?? $contract['rent_cents'] ?? null,
            'version' => is_null($version) ? null : [
                'number' => $version->number,
                'status' => $version->status->value,
                'content_sha256' => $version->content_sha256,
                'parties' => array_map(fn (array $party): array => ['role' => $party['role'], 'name' => $party['name']], $contract['parties'] ?? []),
                'clauses' => $contract['clauses'] ?? [],
                'signatures' => $version->signatures->map(fn (Signature $signature): array => [
                    'role' => $signature->role->value,
                    'name' => $signature->name,
                    'signed_at' => $signature->signed_at->toIso8601ZuluString(),
                ])->all(),
                'has_pdf' => ! is_null($version->document_id),
            ],
        ];
    }
}
