<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Domain\ManagerPermission;
use App\Domain\NoticeKind;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Charge extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<Charge>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('lease', fn (Builder $leases) => $leases->visibleTo($user));
    }

    /**
     * As cobranças do lado de quem recebe: o locador e o administrador com permissão de ver o financeiro.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereHas('lease', fn (Builder $leases) => $leases->managedBy($user, ManagerPermission::Finances));
    }

    /**
     * A cobrança em aberto que vence primeiro.
     *
     * @param  Builder<Charge>  $query
     */
    public function scopeNextForTenant(Builder $query, User $user): void
    {
        $query
            ->where('status', ChargeStatus::Open)
            ->whereHas('lease', fn (Builder $leases) => $leases->where('tenant_id', $user->id))
            ->orderBy('due_on')
            ->orderBy('id');
    }

    /**
     * Trava a cobrança até o fim da transação e a devolve relida. Todo serviço que mexe no dinheiro dela
     * começa por aqui: o UPDATE enfileira os concorrentes nos três bancos, e o MySQL só passa a ler o que
     * já foi gravado se nenhuma consulta vier antes.
     */
    public static function claim(int $chargeId): self
    {
        self::query()->whereKey($chargeId)->update(['updated_at' => now()]);

        return self::query()->findOrFail($chargeId);
    }

    public function isOverdue(): bool
    {
        return $this->status === ChargeStatus::Open && $this->due_on->isBefore(BusinessClock::today());
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === ChargeStatus::Paid => 'Paga',
            $this->status === ChargeStatus::Canceled => 'Cancelada',
            $this->isOverdue() => 'Em atraso',
            default => 'Em aberto',
        };
    }

    /**
     * O passo da régua de avisos em que esta cobrança está hoje.
     */
    public function reminderToday(): ?NoticeKind
    {
        return NoticeKind::reminderFor((int) $this->due_on->diffInDays(BusinessClock::today()));
    }

    public function landlordId(): int
    {
        return $this->lease()->firstOrFail()->landlord_id;
    }

    /**
     * Mês que começa depois da entrega das chaves. Por ele não se deve nada: o que foi pago só pode voltar.
     */
    public function isAfterKeys(): bool
    {
        $keysReturnedOn = $this->lease()->firstOrFail()->keys_returned_on;

        return ! is_null($keysReturnedOn) && $this->competence > Competence::fromDate($keysReturnedOn)->toString();
    }

    /**
     * Ainda há dinheiro do locatário nesta cobrança, contando o estorno que o provedor não concluiu.
     */
    public function holdsMoney(): bool
    {
        return $this->settled_cents > 0 || $this->payments()->whereColumn('refunded_cents', '<', 'amount_cents')->exists();
    }

    public function competenceLabel(): string
    {
        return Competence::fromString($this->competence)->label();
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return HasMany<ChargeItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ChargeItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentRequest, $this>
     */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class)->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChargeStatus::class,
            'due_on' => 'immutable_date',
            'canceled_at' => 'immutable_datetime',
        ];
    }
}
