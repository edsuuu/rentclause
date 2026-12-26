<?php

declare(strict_types=1);

namespace App\Livewire\Maintenance;

use App\Domain\MaintenanceStatus;
use App\Exceptions\MaintenanceException;
use App\Exceptions\PhotoException;
use App\Models\Lease;
use App\Models\MaintenanceMessage;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\Maintenance\ManageMaintenance;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * A conversa de um chamado, nas duas áreas.
 */
final class Show extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $requestId;

    public string $body = '';

    public ?TemporaryUploadedFile $photo = null;

    public function mount(MaintenanceRequest $maintenanceRequest): void
    {
        Gate::authorize('view', $maintenanceRequest);
        $this->requestId = $maintenanceRequest->id;
    }

    /**
     * @throws Throwable
     */
    public function reply(ManageMaintenance $manageMaintenance): void
    {
        $this->resetErrorBag();

        try {
            $manageMaintenance->reply($this->maintenanceRequest(), $this->user(), $this->body, is_null($this->photo) ? null : (string) $this->photo->get());
        } catch (PhotoException $exception) {
            $this->addError('photo', $exception->getMessage());

            return;
        } catch (MaintenanceException $exception) {
            $this->addError('body', $exception->getMessage());

            return;
        }

        $this->photo?->delete();
        $this->reset('body', 'photo');
    }

    public function changeStatus(string $status, ManageMaintenance $manageMaintenance): void
    {
        try {
            $manageMaintenance->changeStatus($this->maintenanceRequest(), MaintenanceStatus::tryFrom($status) ?? abort(404), $this->user());
        } catch (MaintenanceException $exception) {
            $this->addError('status', $exception->getMessage());
        }
    }

    private function maintenanceRequest(): MaintenanceRequest
    {
        $maintenanceRequest = MaintenanceRequest::query()->findOrFail($this->requestId);
        Gate::authorize('view', $maintenanceRequest);

        return $maintenanceRequest;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function messages(MaintenanceRequest $maintenanceRequest, Lease $lease): array
    {
        return $maintenanceRequest->messages()->with('author')->get()->map(fn (MaintenanceMessage $message): array => [
            'id' => $message->id,
            'author' => $message->author?->name,
            'role' => match ($message->author_id) {
                $lease->tenant_id => 'Locatário',
                $lease->landlord_id => 'Locador',
                default => 'Administrador',
            },
            'isMine' => $message->author_id === Auth::id(),
            'body' => $message->body,
            'newStatus' => $message->new_status?->label(),
            'photoUrl' => is_null($message->photo_path) ? null : route('maintenance.photo', [$maintenanceRequest->id, $message->id]),
            'photoWidth' => $message->photo_width,
            'photoHeight' => $message->photo_height,
            'sentAt' => $message->created_at?->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
        ])->all();
    }

    public function render(): View
    {
        $maintenanceRequest = $this->maintenanceRequest();
        $lease = $maintenanceRequest->lease()->with(['property', 'tenant'])->firstOrFail();
        $isTenant = $lease->tenant_id === Auth::id();
        $isResolved = $maintenanceRequest->status === MaintenanceStatus::Resolved;

        return view('livewire.maintenance.show', [
            'status' => $maintenanceRequest->status->label(),
            'isResolved' => $isResolved,
            'property' => $lease->property?->name,
            'tenant' => $lease->tenant?->name,
            'openedOn' => $maintenanceRequest->created_at?->toImmutable()->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
            'messages' => $this->messages($maintenanceRequest, $lease),
            'nextStatuses' => $isTenant
                ? ($isResolved ? [['value' => MaintenanceStatus::Open->value, 'label' => 'Reabrir o chamado']] : [])
                : array_values(array_map(
                    fn (MaintenanceStatus $status): array => ['value' => $status->value, 'label' => 'Marcar como '.$status->inSentence()],
                    array_filter(MaintenanceStatus::cases(), fn (MaintenanceStatus $status): bool => $status !== $maintenanceRequest->status),
                )),
        ]);
    }
}
