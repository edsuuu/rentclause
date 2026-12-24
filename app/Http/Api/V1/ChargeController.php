<?php

declare(strict_types=1);

namespace App\Http\Api\V1;

use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Http\Resources\ChargeResource;
use App\Http\Resources\PaymentRequestResource;
use App\Models\Charge;
use App\Models\User;
use App\Services\Billing\StartPayment;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ChargeController
{
    public function index(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        $charges = Charge::query()->visibleTo($user)->with(ChargeResource::RELATIONS)->orderByDesc('due_on')->orderByDesc('id')->paginate(50);

        return ChargeResource::collection($charges);
    }

    /**
     * Sem cobrança em aberto, "data" vem nulo.
     */
    public function next(#[CurrentUser] User $user): JsonResponse
    {
        $charge = Charge::query()->nextForTenant($user)->with(ChargeResource::RELATIONS)->first();

        return response()->json(['data' => is_null($charge) ? null : new ChargeResource($charge)]);
    }

    public function show(Charge $charge): ChargeResource
    {
        return new ChargeResource($charge->load(ChargeResource::RELATIONS));
    }

    /**
     * @throws PaymentException
     * @throws GatewayException
     */
    public function pay(Charge $charge, StartPayment $startPayment): PaymentRequestResource
    {
        return new PaymentRequestResource($startPayment->start($charge));
    }
}
