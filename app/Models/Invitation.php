<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\InvitationStatus;
use App\Domain\SignatoryRole;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int} $terms
 */
#[Hidden(['token_hash'])]
final class Invitation extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * Ainda pode ser aceito, ou reenviado se venceu.
     *
     * @param  Builder<Invitation>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('used_at')->whereNull('canceled_at');
    }

    /**
     * O convite de locatário traz as condições do contrato; o do fiador e o do cônjuge se ligam a um que existe.
     *
     * @param  Builder<Invitation>  $query
     */
    public function scopeForTenant(Builder $query): void
    {
        $query->where('role', SignatoryRole::Tenant);
    }

    public function status(): InvitationStatus
    {
        return match (true) {
            ! is_null($this->used_at) => InvitationStatus::Accepted,
            ! is_null($this->canceled_at) => InvitationStatus::Canceled,
            $this->expires_at->lessThanOrEqualTo(BusinessClock::now()) => InvitationStatus::Expired,
            is_null($this->sent_at) => InvitationStatus::NotSent,
            default => InvitationStatus::Pending,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => SignatoryRole::class,
            'terms' => 'array',
            'sent_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'canceled_at' => 'immutable_datetime',
        ];
    }
}
