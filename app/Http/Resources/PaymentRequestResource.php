<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\PaymentRequestStatus;
use App\Models\PaymentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentRequest
 */
final class PaymentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isSimulated = $this->provider === 'fake';

        return [
            'status' => $this->status->value,
            'amount_cents' => $this->amount_cents,
            'expires_on' => $this->expires_on->toDateString(),
            'pix_code' => $this->pix_code,
            'is_simulated' => $isSimulated,
            'simulator_url' => $isSimulated && ! is_null($this->provider_payment_id)
                ? route('simulator.show', $this->provider_payment_id)
                : null,
        ];
    }

    /**
     * 202 enquanto outro processo fala com o provedor: o aplicativo consulta de novo.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode($this->status === PaymentRequestStatus::Reserved ? 202 : 200);
    }
}
