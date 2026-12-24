<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentRequestStatus;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PaymentRequest extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * Vale até o fim do dia expires_on, em Brasília.
     */
    public function isUsable(): bool
    {
        return $this->status === PaymentRequestStatus::Active && ! $this->expires_on->isBefore(BusinessClock::today());
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentRequestStatus::class,
            'expires_on' => 'immutable_date',
            'reserved_at' => 'immutable_datetime',
        ];
    }
}
