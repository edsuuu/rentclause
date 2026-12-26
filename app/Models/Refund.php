<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentAllocation;
use App\Domain\RefundMethod;
use App\Domain\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Refund extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * De que parte do pagamento saiu o dinheiro devolvido.
     */
    public function allocation(): PaymentAllocation
    {
        return new PaymentAllocation(
            principalCents: $this->amount_cents - $this->fine_cents - $this->interest_cents - $this->excess_cents,
            fineCents: $this->fine_cents,
            interestCents: $this->interest_cents,
            excessCents: $this->excess_cents,
        );
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => RefundMethod::class,
            'status' => RefundStatus::class,
            'refunded_at' => 'immutable_datetime',
        ];
    }
}
