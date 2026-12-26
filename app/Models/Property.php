<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\LeaseStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Property extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    public function address(): string
    {
        $complement = is_null($this->complement) ? '' : ", {$this->complement}";
        $postalCode = preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $this->postal_code);

        return "{$this->street}, {$this->street_number}{$complement}, {$this->district}, {$this->city}/{$this->state}, CEP {$postalCode}";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id');
    }

    /**
     * @return HasMany<PropertyPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class)->orderBy('id');
    }

    /**
     * @return HasOne<PropertyPhoto, $this>
     */
    public function cover(): HasOne
    {
        return $this->hasOne(PropertyPhoto::class)->oldestOfMany();
    }

    /**
     * @return HasMany<Lease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class)->orderByDesc('id');
    }

    /**
     * @return HasOne<Lease, $this>
     */
    public function activeLease(): HasOne
    {
        return $this->hasOne(Lease::class)->ofMany(['id' => 'max'], fn (Builder $leases) => $leases->where('status', LeaseStatus::Active));
    }
}
