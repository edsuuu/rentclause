<?php

declare(strict_types=1);

namespace App\Livewire\Tenant\Maintenance;

use App\Domain\LeaseStatus;
use App\Domain\MaintenanceStatus;
use App\Exceptions\MaintenanceException;
use App\Exceptions\PhotoException;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\Maintenance\ManageMaintenance;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Os chamados do locatário e o formulário para abrir outro.
 */
final class Index extends Component
{
    use WithFileUploads;

    public string $leaseId = '';

    public string $title = '';

    public string $body = '';

    public ?TemporaryUploadedFile $photo = null;

    public function mount(): void
    {
        $this->leaseId = (string) $this->user()->tenantLeases()->where('status', LeaseStatus::Active)->max('id');
    }

    /**
     * @throws Throwable
     */
    public function open(ManageMaintenance $manageMaintenance): void
    {
        $this->validate([
            'leaseId' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:'.ManageMaintenance::MAX_TITLE_LENGTH],
            'body' => ['required', 'string', 'max:'.ManageMaintenance::MAX_BODY_LENGTH],
        ]);
        /** @var Lease $lease */
        $lease = $this->user()->tenantLeases()->findOrFail((int) $this->leaseId);

        try {
            $request = $manageMaintenance->open($lease, $this->user(), $this->title, $this->body, is_null($this->photo) ? null : (string) $this->photo->get());
        } catch (PhotoException $exception) {
            $this->addError('photo', $exception->getMessage());

            return;
        } catch (MaintenanceException $exception) {
            $this->addError('title', $exception->getMessage());

            return;
        }

        $this->photo?->delete();
        session()->flash('status', 'Chamado aberto. O locador responde por aqui.');
        $this->redirectRoute('tenant.maintenance.show', $request);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public function render(): View
    {
        return view('livewire.tenant.maintenance.index', [
            'leases' => $this->user()->tenantLeases()->where('status', LeaseStatus::Active)->with('property')->latest('id')->get()
                ->mapWithKeys(fn (Lease $lease): array => [$lease->id => (string) $lease->property?->name])->all(),
            'rows' => MaintenanceRequest::query()->whereRelation('lease', 'tenant_id', Auth::id())->with('lease.property')->latest('id')->get()
                ->map(fn (MaintenanceRequest $request): array => [
                    'id' => $request->id,
                    'title' => $request->title,
                    'property' => $request->lease?->property?->name,
                    'openedOn' => $request->created_at?->toImmutable()->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
                    'status' => $request->status->label(),
                    'isResolved' => $request->status === MaintenanceStatus::Resolved,
                ])->all(),
        ]);
    }
}
