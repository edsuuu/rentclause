<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Charge extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<Charge>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('lease', fn (Builder $leases) => $leases->visibleTo($user));
    }

    /**
     * A cobrança em aberto que vence primeiro.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeNextForTenant(Builder $query, User $user): void
    {
        $query
            ->where('status', ChargeStatus::Open)
            ->whereHas('lease', fn (Builder $leases) => $leases->where('tenant_id', $user->id))
            ->orderBy('due_on')
            ->orderBy('id');
    }

    public function isOverdue(): bool
    {
        return $this->status === ChargeStatus::Open && $this->due_on->isBefore(BusinessClock::today());
    }

    public function competenceLabel(): string
    {
        return Competence::fromString($this->competence)->label();
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return HasMany<ChargeItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ChargeItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentRequest, $this>
     */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChargeStatus::class,
            'due_on' => 'immutable_date',
        ];
    }
}
