<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\BusinessDays;
use App\Domain\ChargeItemKind;
use App\Domain\ChargeStatus;
use App\Domain\Competence;
use App\Domain\DueDate;
use App\Domain\LeaseStatus;
use App\Domain\Proration;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Lease;
use App\Models\LeaseTerm;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GenerateCharges
{
    /**
     * Um contrato com problema não impede a cobrança dos outros.
     *
     * @return array{created: int, failed: int}
     */
    public function forAll(): array
    {
        $result = ['created' => 0, 'failed' => 0];
        foreach (Lease::query()->where('status', LeaseStatus::Active)->lazyById(200) as $lease) {
            try {
                $result['created'] += $this->forLease($lease);
            } catch (Throwable $exception) {
                $result['failed']++;
                Log::channel('payments')->error('[ERRO] falha ao gerar as cobranças do contrato', [
                    'exception' => $exception,
                    'lease_id' => $lease->id,
                ]);
            }
        }

        return $result;
    }

    /**
     * Cria o que falta do começo do contrato até o mês de hoje. Rodar de novo, ou em paralelo, não cobra
     * duas vezes: quem decide é a chave única de contrato e competência.
     */
    public function forLease(Lease $lease): int
    {
        if ($lease->status !== LeaseStatus::Active) {
            return 0;
        }

        $lastDay = is_null($lease->keys_returned_on) ? BusinessClock::today() : min(BusinessClock::today(), $lease->keys_returned_on);
        $lastCompetence = Competence::fromDate($lastDay);
        $existing = $lease->charges()->pluck('competence')->all();

        $created = 0;
        for ($competence = Competence::fromDate($lease->starts_on); ! $competence->isAfter($lastCompetence); $competence = $competence->next()) {
            if (! in_array($competence->toString(), $existing, true)) {
                $created += $this->create($lease, $competence);
            }
        }

        return $created;
    }

    /**
     * Confere o contrato de novo na fila dele: se as chaves voltaram enquanto a conta era feita, não nasce cobrança.
     */
    private function create(Lease $lease, Competence $competence): int
    {
        [$firstUsedOn, $lastUsedOn] = $this->usedDays($lease, $competence);
        $term = $lease->terms()->whereDate('starts_on', '<=', $firstUsedOn->toDateString())->reorder('starts_on', 'desc')->firstOrFail();
        $items = $this->items($term, $competence, $firstUsedOn, $lastUsedOn);

        return DB::transaction(function () use ($lease, $competence, $term, $items): int {
            if (Lease::claim($lease->id)->status !== LeaseStatus::Active) {
                return 0;
            }

            $insertedRows = Charge::query()->insertOrIgnore([
                'lease_id' => $lease->id,
                'competence' => $competence->toString(),
                'due_on' => $this->dueOn($lease, $competence)->toDateString(),
                'status' => ChargeStatus::Open->value,
                'total_cents' => array_sum(array_column($items, 'amount_cents')),
                'fine_basis_points' => $term->fine_basis_points,
                'monthly_interest_basis_points' => $term->monthly_interest_basis_points,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($insertedRows === 0) {
                return 0;
            }

            $charge = Charge::query()->where('lease_id', $lease->id)->where('competence', $competence->toString())->firstOrFail();
            ChargeItem::query()->insert(array_map(fn (array $item): array => ['charge_id' => $charge->id, ...$item], $items));

            return 1;
        }, 3);
    }

    /**
     * O primeiro e o último dia de uso dentro da competência. Vale o valor vigente no primeiro.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function usedDays(Lease $lease, Competence $competence): array
    {
        $firstUsedOn = max($lease->starts_on, CarbonImmutable::instance($competence->firstDay()));
        $lastUsedOn = CarbonImmutable::instance($competence->lastDay());
        if (! is_null($lease->keys_returned_on)) {
            $lastUsedOn = min($lastUsedOn, $lease->keys_returned_on);
        }

        return [$firstUsedOn, $lastUsedOn];
    }

    /**
     * @return array<int, array{kind: string, description: string, amount_cents: int}>
     */
    private function items(LeaseTerm $term, Competence $competence, CarbonImmutable $firstUsedOn, CarbonImmutable $lastUsedOn): array
    {
        $usedDays = $lastUsedOn->day - $firstUsedOn->day + 1;
        $suffix = $usedDays === $competence->days() ? '' : " ({$usedDays} de {$competence->days()} dias)";

        $amounts = [
            [ChargeItemKind::Rent, $term->rent_cents, 1],
            [ChargeItemKind::CondoFee, $term->condo_fee_cents, 1],
            [ChargeItemKind::PropertyTax, $term->property_tax_cents, 1],
            [ChargeItemKind::Discount, $term->discount_cents, -1],
        ];

        $items = [];
        foreach ($amounts as [$kind, $monthlyCents, $sign]) {
            if ($monthlyCents > 0) {
                $items[] = [
                    'kind' => $kind->value,
                    'description' => "{$kind->label()} de {$competence->label()}{$suffix}",
                    'amount_cents' => $sign * Proration::share($monthlyCents, $firstUsedOn->day, $lastUsedOn->day, $competence->days()),
                ];
            }
        }

        return $items;
    }

    /**
     * Nenhuma cobrança nasce vencida: contrato que começa ou é assinado depois do dia combinado vence,
     * no mínimo, no dia em que começou ou foi ativado.
     */
    private function dueOn(Lease $lease, Competence $competence): CarbonImmutable
    {
        $businessDays = new BusinessDays((array) config('rentclause.holidays'));
        $dueOn = CarbonImmutable::instance(DueDate::for($competence, $lease->billing_mode, $lease->due_day, $businessDays));
        $activatedOn = BusinessClock::dayOf($lease->activated_at ?? BusinessClock::now());

        return max($dueOn, $lease->starts_on, $activatedOn);
    }
}
