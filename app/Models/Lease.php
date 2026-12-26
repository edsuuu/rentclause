<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\BillingMode;
use App\Domain\EndReason;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionKind;
use App\Domain\ManagerPermission;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\RepossessionBasis;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Lease extends Model
{
    /** @var array<int, string> */
    protected $guarded = [];

    /**
     * @param  Builder<Lease>  $query
     */
    public function scopeSent(Builder $query): void
    {
        $query->where('status', '!=', LeaseStatus::Draft);
    }

    /**
     * Toda lista parte da pessoa: locador vê os seus, locatário vê os que recebeu.
     *
     * @param  Builder<Lease>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $leases) => $leases
            ->where('landlord_id', $user->id)
            ->orWhere(fn (Builder $received) => $received->where('tenant_id', $user->id)->where('status', '!=', LeaseStatus::Draft)));
    }

    /**
     * Os contratos do lado do locador: os da pessoa e os de quem deu a ela esta permissão.
     *
     * @param  Builder<Lease>  $query
     */
    public function scopeManagedBy(Builder $query, User $user, ManagerPermission $permission): void
    {
        $query->whereIn('landlord_id', $user->landlordIdsFor($permission));
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->landlord_id === $user->id
            || ($this->tenant_id === $user->id && $this->status !== LeaseStatus::Draft);
    }

    /**
     * Os contratos em que a pessoa é fiador ou cônjuge do fiador.
     *
     * @param  Builder<Lease>  $query
     */
    public function scopeGuaranteedBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $leases) => $leases->where('guarantor_id', $user->id)->orWhere('guarantor_spouse_id', $user->id));
    }

    public function isGuaranteedBy(User $user): bool
    {
        return in_array($user->id, [$this->guarantor_id, $this->guarantor_spouse_id], true);
    }

    /**
     * Quem lê o texto do contrato. O fiador lê e assina, mas não vê cobrança nem recibo: por isso não entra em
     * visibleTo().
     */
    public function isReadableBy(User $user): bool
    {
        return $this->isVisibleTo($user) || ($this->isGuaranteedBy($user) && $this->status !== LeaseStatus::Draft);
    }

    /**
     * Contrato que ocupa o imóvel em algum dia do período. O ativo que passou do prazo ocupa sem data para acabar.
     *
     * @param  Builder<Lease>  $query
     */
    public function scopeOccupying(Builder $query, int $propertyId, string $startsOn, string $endsOn): void
    {
        $query
            ->where('property_id', $propertyId)
            ->whereIn('status', [LeaseStatus::AwaitingSignature, LeaseStatus::Active])
            ->whereDate('starts_on', '<=', $endsOn)
            ->where(fn (Builder $leases) => $leases
                ->whereDate('ends_on', '>=', $startsOn)
                ->orWhere(fn (Builder $indefinite) => $indefinite
                    ->where('status', LeaseStatus::Active)
                    ->whereDate('ends_on', '<', BusinessClock::today()->toDateString())));
    }

    /**
     * Trava o contrato até o fim da transação e o devolve relido. O mesmo que Charge::claim() faz.
     */
    public static function claim(int $leaseId): self
    {
        self::query()->whereKey($leaseId)->update(['updated_at' => now()]);

        return self::query()->findOrFail($leaseId);
    }

    /**
     * Passou do prazo sem ninguém encerrar (Lei 8.245/1991, arts. 46, § 1º, e 47).
     */
    public function isIndefinite(): bool
    {
        return $this->status === LeaseStatus::Active && LeaseRules::isIndefinite($this->starts_on, $this->ends_on, BusinessClock::today());
    }

    public function statusLabel(): string
    {
        return $this->isIndefinite() ? 'Ativo, por prazo indeterminado' : $this->status->label();
    }

    /**
     * Os valores que valem no dia; antes do começo, os do começo. Nulo em contrato que ainda não foi ativado.
     */
    public function termOn(CarbonImmutable $day): ?LeaseTerm
    {
        return $this->terms->last(fn (LeaseTerm $term): bool => $term->starts_on->lessThanOrEqualTo($day)) ?? $this->terms->first();
    }

    /**
     * De quando é o aluguel de hoje: o começo, o último reajuste ou o último acordo que mudou o valor.
     */
    public function rentChangedOn(): CarbonImmutable
    {
        $changedOn = $this->starts_on;
        $rentCents = null;
        foreach ($this->terms as $term) {
            if (! is_null($term->adjustment_basis_points) || $term->rent_cents !== ($rentCents ?? $term->rent_cents)) {
                $changedOn = $term->starts_on;
            }
            $rentCents = $term->rent_cents;
        }

        return $changedOn;
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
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
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function guarantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guarantor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function guarantorSpouse(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guarantor_spouse_id');
    }

    /**
     * @return HasMany<LeaseVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(LeaseVersion::class)->orderBy('number');
    }

    /**
     * A última versão do contrato, sem os aditivos.
     *
     * @return HasOne<LeaseVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(LeaseVersion::class)->ofMany(['number' => 'max'], fn (Builder $versions) => $versions->where('kind', LeaseVersionKind::Contract));
    }

    /**
     * O pedido de saída que ainda vale.
     *
     * @return HasOne<ExitRequest, $this>
     */
    public function openExitRequest(): HasOne
    {
        return $this->hasOne(ExitRequest::class, 'open_lease_id');
    }

    /**
     * @return HasOne<Settlement, $this>
     */
    public function settlement(): HasOne
    {
        return $this->hasOne(Settlement::class);
    }

    /**
     * @return HasMany<LeaseTerm, $this>
     */
    public function terms(): HasMany
    {
        return $this->hasMany(LeaseTerm::class)->orderBy('starts_on');
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class)->orderBy('id');
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class)->orderBy('competence');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LeaseStatus::class,
            'guarantee_type' => GuaranteeType::class,
            'billing_mode' => BillingMode::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'activated_at' => 'immutable_datetime',
            'keys_returned_on' => 'immutable_date',
            'guarantor_marital_status' => MaritalStatus::class,
            'guarantor_property_regime' => PropertyRegime::class,
            'is_spouse_waived' => 'boolean',
            'end_reason' => EndReason::class,
            'end_basis' => RepossessionBasis::class,
            'exit_noticed_on' => 'immutable_date',
            'is_job_transfer' => 'boolean',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
