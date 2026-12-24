<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_email_verified' => ! is_null($this->email_verified_at),
            'roles' => array_keys(array_filter([
                'landlord' => $this->isLandlord(),
                'tenant' => $this->isTenant(),
            ])),
        ];
    }
}
