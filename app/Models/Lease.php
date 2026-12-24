<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\BillingMode;
use App\Domain\GuaranteeType;
use App\Domain\LeaseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Lease extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<Lease>  $query
     */
    public function scopeSent(Builder $query): void
    {
        $query->where('status', '!=', LeaseStatus::Draft);
    }

    /**
     * Toda lista parte da pessoa: locador vê os seus, locatário vê os que recebeu.
     *
     * @param  Builder<Lease>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $leases) => $leases
            ->where('landlord_id', $user->id)
            ->orWhere(fn (Builder $received) => $received->where('tenant_id', $user->id)->where('status', '!=', LeaseStatus::Draft)));
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->landlord_id === $user->id
            || ($this->tenant_id === $user->id && $this->status !== LeaseStatus::Draft);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    /**
     * @return HasMany<LeaseVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(LeaseVersion::class)->orderBy('number');
    }

    /**
     * @return HasOne<LeaseVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(LeaseVersion::class)->ofMany('number');
    }

    /**
     * @return HasMany<LeaseTerm, $this>
     */
    public function terms(): HasMany
    {
        return $this->hasMany(LeaseTerm::class)->orderBy('starts_on');
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class)->orderBy('competence');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LeaseStatus::class,
            'guarantee_type' => GuaranteeType::class,
            'billing_mode' => BillingMode::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'activated_at' => 'immutable_datetime',
            'keys_returned_on' => 'immutable_date',
        ];
    }
}
