<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * O que o provedor simulado guarda do lado dele. Só o FakeGateway lê e grava.
 */
final class FakeCharge extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentRequestStatus::class,
            'expires_on' => 'immutable_date',
            'paid_at' => 'immutable_datetime',
        ];
    }
}
