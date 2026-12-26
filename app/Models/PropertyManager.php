<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ManagerPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma pessoa que cuida dos imóveis de um locador. Vale para todos os imóveis dele.
 */
final class PropertyManager extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<PropertyManager>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('accepted_at')->whereNull('revoked_at');
    }

    /**
     * @param  Builder<PropertyManager>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    /**
     * Os convites que esperam esta pessoa. Sem e-mail confirmado não aparece nenhum: a conta pode ser de outro.
     *
     * @param  Builder<PropertyManager>  $query
     */
    public function scopeOfferedTo(Builder $query, User $user): void
    {
        $query->pending()->when(
            $user->hasVerifiedEmail(),
            fn (Builder $offers) => $offers->where('email', $user->email),
            fn (Builder $offers) => $offers->whereNull('email'),
        );
    }

    /**
     * @return array<int, ManagerPermission>
     */
    public function permissions(): array
    {
        return array_values(array_filter(ManagerPermission::cases(), fn (ManagerPermission $permission): bool => (bool) $this->getAttribute($permission->value)));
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
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_view_finances' => 'boolean',
            'can_handle_maintenance' => 'boolean',
            'can_manage_leases' => 'boolean',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
