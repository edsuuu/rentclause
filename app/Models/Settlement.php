<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SettlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use JsonException;

final class Settlement extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * O que o locador enviou, já lido. Nulo enquanto ele prepara.
     *
     * @return array<string, mixed>|null
     *
     * @throws JsonException
     */
    public function statement(): ?array
    {
        return is_null($this->content) ? null : json_decode($this->content, true, 32, JSON_THROW_ON_ERROR);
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
            'status' => SettlementStatus::class,
            'sent_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
        ];
    }
}
