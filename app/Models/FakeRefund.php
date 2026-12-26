<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * O estorno do lado do provedor simulado. Só o FakeGateway lê e grava.
 */
final class FakeRefund extends Model
{
    public $timestamps = false;

    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['refunded_at' => 'immutable_datetime'];
    }
}
