<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SignatoryRole;
use Illuminate\Database\Eloquent\Model;

final class Signature extends Model
{
    public $timestamps = false;

    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => SignatoryRole::class,
            'email_verified_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
        ];
    }
}
