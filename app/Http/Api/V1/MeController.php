<?php

declare(strict_types=1);

namespace App\Http\Api\V1;

use App\Http\Resources\MeResource;
use Illuminate\Http\Request;

final class MeController
{
    public function __invoke(Request $request): MeResource
    {
        return new MeResource($request->user());
    }
}
