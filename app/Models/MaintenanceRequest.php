<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\MaintenanceStatus;
use App\Domain\ManagerPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O chamado de conserto: o locatário abre, e a conversa e as mudanças de estado ficam nas mensagens.
 */
final class MaintenanceRequest extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<MaintenanceRequest>  $query
     */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereHas('lease', fn (Builder $leases) => $leases->managedBy($user, ManagerPermission::Maintenance));
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return HasMany<MaintenanceMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MaintenanceMessage::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MaintenanceStatus::class,
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
