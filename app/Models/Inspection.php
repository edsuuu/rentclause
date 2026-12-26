<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\InspectionKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O estado do imóvel na entrada ou na saída. Trava quando o locador e o locatário aceitam a mesma revisão.
 */
final class Inspection extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    public function isLocked(): bool
    {
        return ! is_null($this->locked_at);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isLocked() => 'Aceita pelas duas partes',
            ! is_null($this->landlord_accepted_at) => 'Falta o locatário aceitar',
            ! is_null($this->tenant_accepted_at) => 'Falta o locador aceitar',
            default => 'Em preparação',
        };
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return HasMany<InspectionRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(InspectionRoom::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => InspectionKind::class,
            'landlord_accepted_at' => 'immutable_datetime',
            'tenant_accepted_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
        ];
    }
}
