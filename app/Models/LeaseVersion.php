<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\LeaseVersionKind;
use App\Domain\LeaseVersionStatus;
use App\Domain\SignatoryRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use JsonException;

final class LeaseVersion extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * Trava a versão até o fim da transação e a devolve relida, para assinatura, cancelamento e recusa não se
     * cruzarem.
     */
    public static function claim(int $versionId): self
    {
        self::query()->whereKey($versionId)->update(['updated_at' => now()]);

        return self::query()->findOrFail($versionId);
    }

    /**
     * O JSON canônico, já lido. A coluna guarda o texto exato que gerou o hash.
     *
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function contract(): array
    {
        return json_decode($this->content, true, 32, JSON_THROW_ON_ERROR);
    }

    /**
     * Quem precisa assinar, pelo conteúdo travado: identificador da pessoa e papel.
     *
     * @return array<int, SignatoryRole>
     *
     * @throws JsonException
     */
    public function signatories(): array
    {
        $signatories = [];
        foreach ($this->contract()['parties'] as $party) {
            $signatories[(int) $party['user_id']] = SignatoryRole::from($party['role']);
        }

        return $signatories;
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * @return HasMany<Signature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class)->orderBy('signed_at');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LeaseVersionKind::class,
            'status' => LeaseVersionStatus::class,
            'locked_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }
}
