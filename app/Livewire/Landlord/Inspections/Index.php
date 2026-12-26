<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Inspections;

use App\Domain\InspectionKind;
use App\Domain\LeaseStatus;
use App\Domain\ManagerPermission;
use App\Exceptions\InspectionException;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\User;
use App\Services\Inspections\ManageInspection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * As vistorias de cada contrato, e o botão para começar a que falta.
 */
final class Index extends Component
{
    use WithPagination;

    public function start(int $leaseId, string $kind, ManageInspection $manageInspection): void
    {
        $lease = $this->leases()->findOrFail($leaseId);

        try {
            $inspection = $manageInspection->start($lease, InspectionKind::tryFrom($kind) ?? abort(404), $this->user());
        } catch (InspectionException $exception) {
            $this->addError('inspection', $exception->getMessage());

            return;
        }

        $this->redirectRoute('landlord.inspections.show', $inspection);
    }

    /**
     * @return Builder<Lease>
     */
    private function leases(): Builder
    {
        return Lease::query()->managedBy($this->user(), ManagerPermission::Leases)->whereIn('status', [LeaseStatus::Active, LeaseStatus::Ended]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public function render(): View
    {
        $leases = $this->leases()->with(['property', 'tenant', 'inspections'])->latest('id')->paginate(20);

        return view('livewire.landlord.inspections.index', [
            'leases' => $leases,
            'rows' => $leases->getCollection()->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'property' => $lease->property?->name,
                'tenant' => $lease->tenant?->name,
                'lease' => $lease->statusLabel(),
                'inspections' => array_map(function (InspectionKind $kind) use ($lease): array {
                    /** @var Inspection|null $inspection */
                    $inspection = $lease->inspections->firstWhere('kind', $kind);

                    return [
                        'kind' => $kind->value,
                        'label' => $kind->label(),
                        'id' => $inspection?->id,
                        'status' => $inspection?->statusLabel(),
                        'isLocked' => $inspection?->isLocked() === true,
                        'canStart' => is_null($inspection) && ($kind === InspectionKind::Exit || $lease->status === LeaseStatus::Active),
                    ];
                }, InspectionKind::cases()),
            ])->all(),
        ]);
    }
}
