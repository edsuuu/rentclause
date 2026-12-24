<?php

declare(strict_types=1);

namespace App\Http\Api\V1;

use App\Http\Resources\ReceiptResource;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ReceiptController
{
    public function index(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        $receipts = Receipt::query()->visibleTo($user)->with(ReceiptResource::RELATIONS)->orderByDesc('issued_at')->orderByDesc('id')->paginate(50);

        return ReceiptResource::collection($receipts);
    }
}
