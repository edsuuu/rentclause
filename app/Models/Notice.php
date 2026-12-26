<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\NoticeKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um e-mail na caixa de saída.
 */
final class Notice extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<Notice>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('sent_at')->whereNull('discarded_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return BelongsTo<Charge, $this>
     */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => NoticeKind::class,
            'reserved_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'discarded_at' => 'immutable_datetime',
        ];
    }
}
