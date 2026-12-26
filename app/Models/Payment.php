<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\PaymentAllocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Payment extends Model
{
    public const string MANUAL = 'manual';

    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * O que este pagamento abateu, como foi gravado na baixa.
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
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /**
     * @return HasOne<Receipt, $this>
     */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['paid_at' => 'immutable_datetime'];
    }
}
