<?php

declare(strict_types=1);

namespace App\Livewire\Inspections;

use App\Domain\InspectionKind;
use App\Exceptions\InspectionException;
use App\Exceptions\PhotoException;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\InspectionRoom;
use App\Models\User;
use App\Services\Inspections\ManageInspection;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * A vistoria nas duas áreas: montar cômodo a cômodo, comparar a saída com a entrada e aceitar.
 */
final class Show extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $inspectionId;

    public string $roomName = '';

    /** @var array<int, string> */
    public array $notes = [];

    /** @var array<int, array<int, TemporaryUploadedFile>> */
    public array $uploads = [];

    public string $notice = '';

    public function mount(Inspection $inspection): void
    {
        Gate::authorize('view', $inspection);
        $this->inspectionId = $inspection->id;
    }

    public function addRoom(ManageInspection $manageInspection): void
    {
        $this->attempt('roomName', function () use ($manageInspection): string {
            $room = $manageInspection->addRoom($this->inspection(), $this->roomName);
            $this->reset('roomName');

            return "Cômodo {$room->name} incluído.";
        });
    }

    /**
     * O texto vai junto de qualquer botão da tela, então ele é guardado antes: ninguém aceita sem ver a própria nota.
     */
    public function updatedNotes(mixed $notes, string|int|null $roomId, ManageInspection $manageInspection): void
    {
        $this->saveNotes((int) $roomId, $manageInspection);
    }

    public function saveNotes(int $roomId, ManageInspection $manageInspection): void
    {
        $this->attempt("notes.{$roomId}", function () use ($roomId, $manageInspection): string {
            $room = $this->room($roomId);
            $manageInspection->describeRoom($room, $this->notes[$roomId] ?? '');

            return "Descrição de {$room->name} guardada.";
        });
    }

    public function removeRoom(int $roomId, ManageInspection $manageInspection): void
    {
        $this->attempt("notes.{$roomId}", function () use ($roomId, $manageInspection): string {
            $room = $this->room($roomId);
            $manageInspection->removeRoom($room);

            return "Cômodo {$room->name} retirado.";
        });
    }

    /**
     * Cada foto é gravada assim que chega. A recusada não derruba as outras.
     *
     * @throws Throwable
     */
    public function updatedUploads(mixed $files, string|int|null $roomId, ManageInspection $manageInspection): void
    {
        $room = $this->room((int) $roomId);
        $this->resetErrorBag();
        $storedCount = 0;
        foreach (is_array($files) ? $files : [] as $file) {
            if (! $file instanceof TemporaryUploadedFile) {
                continue;
            }

            try {
                $manageInspection->addPhoto($room, (string) $file->get(), $this->user());
                $storedCount++;
            } catch (PhotoException|InspectionException $exception) {
                $this->addError("uploads.{$room->id}", "{$file->getClientOriginalName()}: {$exception->getMessage()}");
            } finally {
                $file->delete();
            }
        }

        $this->reset('uploads');
        $this->notice = match ($storedCount) {
            0 => '',
            1 => "Foto guardada em {$room->name}.",
            default => "{$storedCount} fotos guardadas em {$room->name}.",
        };
    }

    public function removePhoto(int $photoId, ManageInspection $manageInspection): void
    {
        $this->attempt('inspection', function () use ($photoId, $manageInspection): string {
            $photo = InspectionPhoto::query()->whereRelation('room', 'inspection_id', $this->inspection()->id)->findOrFail($photoId);
            $manageInspection->removePhoto($photo, $this->user());

            return 'Foto apagada.';
        });
    }

    /**
     * @param  int  $revision  a que estava desenhada na tela
     */
    public function accept(int $revision, ManageInspection $manageInspection): void
    {
        $this->attempt('accept', function () use ($revision, $manageInspection): string {
            $inspection = $this->inspection();
            $manageInspection->accept($inspection, $revision, $this->user());

            return $inspection->refresh()->isLocked() ? 'Vistoria aceita pelas duas partes. Ela não muda mais.' : 'Você aceitou a vistoria. Falta a outra parte.';
        });
    }

    /**
     * @param  Closure(): string  $action  devolve o aviso de sucesso
     */
    private function attempt(string $field, Closure $action): void
    {
        $this->resetErrorBag();
        $this->reset('notice');

        try {
            $this->notice = $action();
        } catch (InspectionException $exception) {
            $this->addError($field, $exception->getMessage());
        }
    }

    private function inspection(): Inspection
    {
        $inspection = Inspection::query()->with('lease')->findOrFail($this->inspectionId);
        Gate::authorize('view', $inspection);

        return $inspection;
    }

    private function room(int $roomId): InspectionRoom
    {
        /** @var InspectionRoom $room */
        $room = $this->inspection()->rooms()->findOrFail($roomId);

        return $room;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * Os cômodos desta vistoria e, na de saída, o mesmo cômodo na entrada, casado pelo nome. O que só existe na
     * entrada também aparece, para a falta ficar à vista.
     *
     * @return array<int, array{name: string, before: array<string, mixed>|null, now: array<string, mixed>|null}>
     */
    private function rooms(Inspection $inspection, ?Inspection $entry): array
    {
        $rooms = [];
        foreach ($entry->rooms ?? [] as $room) {
            $rooms[mb_strtolower($room->name)] = ['name' => $room->name, 'before' => $this->side($room), 'now' => null];
        }
        foreach ($inspection->rooms()->with('photos.author')->get() as $room) {
            $key = mb_strtolower($room->name);
            $rooms[$key] = ['name' => $room->name, 'before' => $rooms[$key]['before'] ?? null, 'now' => $this->side($room)];
        }

        return array_values($rooms);
    }

    /**
     * @return array<string, mixed>
     */
    private function side(InspectionRoom $room): array
    {
        return [
            'id' => $room->id,
            'notes' => $room->notes,
            'photos' => $room->photos->map(fn (InspectionPhoto $photo): array => [
                'id' => $photo->id,
                'url' => route('inspections.photo', [$room->inspection_id, $photo->id]),
                'width' => $photo->width,
                'height' => $photo->height,
                'author' => $photo->author?->name,
                'isMine' => $photo->author_id === Auth::id(),
            ])->all(),
            'isFull' => $room->photos->count() >= ManageInspection::MAX_PHOTOS_PER_ROOM,
        ];
    }

    private function instant(?CarbonImmutable $instant): ?string
    {
        return $instant?->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i');
    }

    public function render(): View
    {
        $inspection = $this->inspection();
        $lease = $inspection->lease()->with(['property', 'landlord', 'tenant'])->firstOrFail();
        $entry = $inspection->kind === InspectionKind::Entry ? null : Inspection::query()
            ->where('lease_id', $lease->id)
            ->where('kind', InspectionKind::Entry)
            ->with('rooms.photos.author')
            ->first();
        if ($this->getErrorBag()->isEmpty()) {
            $this->notes = $inspection->rooms()->pluck('notes', 'id')->map(fn (?string $notes): string => (string) $notes)->all();
        }
        $isLocked = $inspection->isLocked();
        $hasAccepted = match (Auth::id()) {
            $lease->landlord_id => ! is_null($inspection->landlord_accepted_at),
            $lease->tenant_id => ! is_null($inspection->tenant_accepted_at),
            default => null,
        };

        return view('livewire.inspections.show', [
            'property' => $lease->property?->name,
            'address' => $lease->property?->address(),
            'status' => $inspection->statusLabel(),
            'isLocked' => $isLocked,
            'lockedAt' => $this->instant($inspection->locked_at),
            'isComparing' => ! is_null($entry),
            'isMissingEntry' => $inspection->kind === InspectionKind::Exit && is_null($entry),
            'rooms' => $this->rooms($inspection, $entry),
            'revision' => $inspection->revision,
            'parties' => [
                ['role' => 'Locador', 'name' => $lease->landlord?->name, 'acceptedAt' => $this->instant($inspection->landlord_accepted_at)],
                ['role' => 'Locatário', 'name' => $lease->tenant?->name, 'acceptedAt' => $this->instant($inspection->tenant_accepted_at)],
            ],
            'canAccept' => ! $isLocked && $hasAccepted === false,
            'isManager' => is_null($hasAccepted),
            'maxPhotos' => ManageInspection::MAX_PHOTOS_PER_ROOM,
            'maxNotes' => ManageInspection::MAX_NOTE_LENGTH,
        ]);
    }
}
