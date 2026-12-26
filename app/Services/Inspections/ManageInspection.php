<?php

declare(strict_types=1);

namespace App\Services\Inspections;

use App\Domain\AuditAction;
use App\Domain\InspectionKind;
use App\Domain\LeaseStatus;
use App\Exceptions\InspectionException;
use App\Exceptions\PhotoException;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Models\InspectionRoom;
use App\Models\Lease;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Photos\PhotoStore;
use App\Support\BusinessClock;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A vistoria é montada pelos dois lados e vale quando os dois aceitam a mesma revisão. Toda mudança soma uma
 * revisão e desfaz o aceite que já houver, para ninguém ter aceitado o que não viu.
 */
final class ManageInspection
{
    public const int MAX_ROOMS = 20;

    public const int MAX_PHOTOS_PER_ROOM = 12;

    public const int MAX_NOTE_LENGTH = 1_000;

    private const int MAX_NAME_LENGTH = 60;

    public function __construct(
        private readonly PhotoStore $photoStore,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * Uma de cada tipo por contrato. A de saída nasce com os cômodos da entrada, para as duas se compararem.
     *
     * @throws InspectionException
     */
    public function start(Lease $lease, InspectionKind $kind, User $author): Inspection
    {
        $allowed = $kind === InspectionKind::Entry ? [LeaseStatus::Active] : [LeaseStatus::Active, LeaseStatus::Ended];
        if (! in_array($lease->status, $allowed, true)) {
            throw new InspectionException($kind === InspectionKind::Entry
                ? 'A vistoria de entrada começa com o contrato ativo.'
                : 'A vistoria de saída precisa de um contrato ativo ou encerrado.');
        }

        return DB::transaction(function () use ($lease, $kind, $author): Inspection {
            $inspection = Inspection::query()->firstOrCreate(['lease_id' => $lease->id, 'kind' => $kind], ['author_id' => $author->id]);
            if (! $inspection->wasRecentlyCreated || $kind === InspectionKind::Entry) {
                return $inspection;
            }

            $entry = Inspection::query()->where('lease_id', $lease->id)->where('kind', InspectionKind::Entry)->with('rooms')->first();
            foreach ($entry->rooms ?? [] as $room) {
                $inspection->rooms()->create(['name' => $room->name]);
            }

            return $inspection;
        }, 3);
    }

    /**
     * @throws InspectionException
     */
    public function addRoom(Inspection $inspection, string $name): InspectionRoom
    {
        $name = mb_trim($name);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InspectionException('Escreva o nome do cômodo, com até '.self::MAX_NAME_LENGTH.' letras.');
        }

        return $this->change($inspection->id, function () use ($inspection, $name): InspectionRoom {
            $names = $inspection->rooms()->pluck('name');
            if ($names->contains(fn (string $existing): bool => mb_strtolower($existing) === mb_strtolower($name))) {
                throw new InspectionException("O cômodo {$name} já está na vistoria.");
            }
            if ($names->count() >= self::MAX_ROOMS) {
                throw new InspectionException('A vistoria guarda até '.self::MAX_ROOMS.' cômodos.');
            }

            return $inspection->rooms()->create(['name' => $name]);
        });
    }

    /**
     * @throws InspectionException
     */
    public function describeRoom(InspectionRoom $room, string $notes): void
    {
        $notes = mb_trim($notes);
        if (mb_strlen($notes) > self::MAX_NOTE_LENGTH) {
            throw new InspectionException('A descrição aceita até '.self::MAX_NOTE_LENGTH.' letras.');
        }
        if ($notes === (string) $room->notes) {
            return;
        }

        $this->change($room->inspection_id, fn (): bool => $room->update(['notes' => $notes === '' ? null : $notes]));
    }

    /**
     * Só cômodo sem foto: a foto é prova, e cada um só apaga a que enviou.
     *
     * @throws InspectionException
     */
    public function removeRoom(InspectionRoom $room): void
    {
        $this->change($room->inspection_id, function () use ($room): void {
            if ($room->photos()->exists()) {
                throw new InspectionException('Este cômodo tem fotos. Quem enviou precisa apagar antes.');
            }

            $room->delete();
        });
    }

    /**
     * @throws InspectionException
     * @throws PhotoException
     * @throws Throwable
     */
    public function addPhoto(InspectionRoom $room, string $contents, User $author): InspectionPhoto
    {
        $this->assertUnlocked($room->inspection()->firstOrFail());

        return $this->photoStore->store("inspections/{$room->inspection_id}", $contents, fn (array $photo): InspectionPhoto => $this->change($room->inspection_id, function () use ($room, $photo, $author): InspectionPhoto {
            if ($room->photos()->count() >= self::MAX_PHOTOS_PER_ROOM) {
                throw new InspectionException('Cada cômodo guarda até '.self::MAX_PHOTOS_PER_ROOM.' fotos.');
            }

            return $room->photos()->create([...$photo, 'author_id' => $author->id]);
        }));
    }

    /**
     * @throws InspectionException
     */
    public function removePhoto(InspectionPhoto $photo, User $author): void
    {
        if ($photo->author_id !== $author->id) {
            throw new InspectionException('Só quem enviou a foto pode apagar.');
        }

        $this->change($photo->room()->firstOrFail()->inspection_id, fn (): ?bool => $photo->delete());
        Storage::disk('local')->delete($photo->path);
    }

    /**
     * @param  int  $revision  a revisão que a pessoa tinha na tela; se outra entrou no meio, o aceite não vale
     *
     * @throws InspectionException
     */
    public function accept(Inspection $inspection, int $revision, User $user): void
    {
        $lease = $inspection->lease()->firstOrFail();
        $column = match ($user->id) {
            $lease->landlord_id => 'landlord_accepted_at',
            $lease->tenant_id => 'tenant_accepted_at',
            default => throw new InspectionException('Só o locador e o locatário aceitam a vistoria.'),
        };
        if (InspectionPhoto::query()->whereRelation('room', 'inspection_id', $inspection->id)->doesntExist()) {
            throw new InspectionException('Envie pelo menos uma foto antes de aceitar.');
        }

        DB::transaction(function () use ($inspection, $revision, $column, $user, $lease): void {
            $affectedRows = Inspection::query()
                ->whereKey($inspection->id)
                ->where('revision', $revision)
                ->whereNull('locked_at')
                ->whereNull($column)
                ->update([$column => BusinessClock::now()]);
            if ($affectedRows === 0) {
                throw new InspectionException('A vistoria mudou enquanto você lia. Confira de novo antes de aceitar.');
            }

            Inspection::query()
                ->whereKey($inspection->id)
                ->whereNotNull('landlord_accepted_at')
                ->whereNotNull('tenant_accepted_at')
                ->update(['locked_at' => BusinessClock::now()]);
            $this->auditLog->add($user, AuditAction::InspectionAccepted, $inspection->id, $lease->landlord_id);
        }, 3);
    }

    /**
     * O UPDATE vem primeiro: ele enfileira os concorrentes e recusa vistoria travada, antes de qualquer leitura.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     *
     * @throws InspectionException
     */
    private function change(int $inspectionId, Closure $write): mixed
    {
        return DB::transaction(function () use ($inspectionId, $write): mixed {
            $affectedRows = Inspection::query()
                ->whereKey($inspectionId)
                ->whereNull('locked_at')
                ->increment('revision', 1, ['landlord_accepted_at' => null, 'tenant_accepted_at' => null]);
            if ($affectedRows === 0) {
                throw $this->locked();
            }

            return $write();
        }, 3);
    }

    /**
     * Recusa antes de abrir a imagem. A palavra final é a do UPDATE em change().
     *
     * @throws InspectionException
     */
    private function assertUnlocked(Inspection $inspection): void
    {
        if ($inspection->isLocked()) {
            throw $this->locked();
        }
    }

    private function locked(): InspectionException
    {
        return new InspectionException('As duas partes já aceitaram esta vistoria. Ela não muda mais.');
    }
}
