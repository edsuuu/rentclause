<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ManagerPermission;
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

    public const string DELETED_DOMAIN = 'conta-apagada.invalid';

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
     * As permissões que algum locador deu a esta pessoa e que ainda valem.
     *
     * @return array<int, ManagerPermission>
     */
    public function managerPermissions(): array
    {
        $managements = PropertyManager::query()->active()->where('manager_id', $this->id)->get();

        return array_values(array_filter(
            ManagerPermission::cases(),
            fn (ManagerPermission $permission): bool => $managements->contains($permission->value, true),
        ));
    }

    /**
     * Quem ajuda esta pessoa como locadora, com convite aberto, aceito ou encerrado.
     *
     * @return HasMany<PropertyManager, $this>
     */
    public function managers(): HasMany
    {
        return $this->hasMany(PropertyManager::class, 'landlord_id');
    }

    /**
     * Os locadores por quem a pessoa pode agir: ela mesma e quem deu a ela esta permissão. É a única conta de
     * acesso do administrador: política e lista partem daqui.
     *
     * @return array<int, int>
     */
    public function landlordIdsFor(ManagerPermission $permission): array
    {
        return [$this->id, ...PropertyManager::query()->active()->where('manager_id', $this->id)->where($permission->value, true)->pluck('landlord_id')->all()];
    }

    public function actsFor(int $landlordId, ManagerPermission $permission): bool
    {
        return in_array($landlordId, $this->landlordIdsFor($permission), true);
    }

    /**
     * A conta apagada continua existindo sem dado pessoal, porque o contrato aponta para ela.
     */
    public function isDeleted(): bool
    {
        return str_ends_with($this->email, '@'.self::DELETED_DOMAIN);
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
