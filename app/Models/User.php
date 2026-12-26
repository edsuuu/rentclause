<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

#[Fillable(['name', 'cpf', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens, Notifiable;

    /**
     * Papel não é coluna: vem do que a pessoa tem.
     */
    public function isLandlord(): bool
    {
        return $this->properties()->exists() || $this->landlordLeases()->exists();
    }

    public function isTenant(): bool
    {
        return $this->tenantLeases()->exists();
    }

    /**
     * Aceitou um convite, mas o contrato ainda é rascunho do locador.
     */
    public function isInvited(): bool
    {
        return $this->acceptedInvitations()->exists();
    }

    public function isGuarantor(): bool
    {
        return Lease::query()->guaranteedBy($this)->exists();
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function acceptedInvitations(): HasMany
    {
        return $this->hasMany(Invitation::class)->forTenant();
    }

    /**
     * @return HasMany<Property, $this>
     */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'landlord_id');
    }

    /**
     * @return HasMany<Lease, $this>
     */
    public function landlordLeases(): HasMany
    {
        return $this->hasMany(Lease::class, 'landlord_id');
    }

    /**
     * Rascunho é só do locador.
     *
     * @return HasMany<Lease, $this>
     */
    public function tenantLeases(): HasMany
    {
        return $this->hasMany(Lease::class, 'tenant_id')->sent();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }
}
