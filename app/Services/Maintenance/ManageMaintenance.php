<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use App\Domain\AuditAction;
use App\Domain\LeaseStatus;
use App\Domain\MaintenanceStatus;
use App\Exceptions\MaintenanceException;
use App\Exceptions\PhotoException;
use App\Models\Lease;
use App\Models\MaintenanceMessage;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Services\Photos\PhotoStore;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * O chamado do locatário: a conversa, as fotos e as mudanças de estado, na ordem em que aconteceram.
 */
final class ManageMaintenance
{
    public const int MAX_BODY_LENGTH = 2_000;

    public const int MAX_TITLE_LENGTH = 80;

    public function __construct(
        private readonly PhotoStore $photoStore,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * @param  string|null  $photo  os bytes da foto
     *
     * @throws MaintenanceException
     * @throws PhotoException
     * @throws Throwable
     */
    public function open(Lease $lease, User $tenant, string $title, string $body, ?string $photo = null): MaintenanceRequest
    {
        if ($lease->tenant_id !== $tenant->id || $lease->status !== LeaseStatus::Active) {
            throw new MaintenanceException('Só o locatário abre chamado, e só com o contrato ativo.');
        }

        $title = mb_trim($title);
        if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            throw new MaintenanceException('Diga o que precisa de conserto, com até '.self::MAX_TITLE_LENGTH.' letras.');
        }

        $body = $this->body($body, hasPhoto: false);

        return $this->withPhoto($lease, $photo, fn (array $columns): MaintenanceRequest => DB::transaction(function () use ($lease, $tenant, $title, $body, $columns): MaintenanceRequest {
            $maintenanceRequest = MaintenanceRequest::query()->create([
                'lease_id' => $lease->id,
                'author_id' => $tenant->id,
                'title' => $title,
                'status' => MaintenanceStatus::Open,
                'created_at' => BusinessClock::now(),
            ]);
            $maintenanceRequest->messages()->create([...$columns, 'author_id' => $tenant->id, 'body' => $body, 'created_at' => BusinessClock::now()]);

            return $maintenanceRequest;
        }, 3));
    }

    /**
     * @param  string|null  $photo  os bytes da foto
     *
     * @throws MaintenanceException
     * @throws PhotoException
     * @throws Throwable
     */
    public function reply(MaintenanceRequest $maintenanceRequest, User $author, string $body, ?string $photo = null): MaintenanceMessage
    {
        $body = $this->body($body, hasPhoto: ! is_null($photo));

        return $this->withPhoto($maintenanceRequest->lease()->firstOrFail(), $photo, fn (array $columns): MaintenanceMessage => DB::transaction(function () use ($maintenanceRequest, $author, $body, $columns): MaintenanceMessage {
            $maintenanceRequest->touch();

            return $maintenanceRequest->messages()->create([...$columns, 'author_id' => $author->id, 'body' => $body === '' ? null : $body, 'created_at' => BusinessClock::now()]);
        }, 3));
    }

    /**
     * O lado do locador muda para qualquer estado; o locatário só reabre o que foi dado como resolvido. Repetir o
     * mesmo estado não grava nada.
     *
     * @throws MaintenanceException
     */
    public function changeStatus(MaintenanceRequest $maintenanceRequest, MaintenanceStatus $status, User $author): void
    {
        $lease = $maintenanceRequest->lease()->firstOrFail();
        $isTenant = $lease->tenant_id === $author->id;
        if ($isTenant && $status !== MaintenanceStatus::Open) {
            throw new MaintenanceException('Quem marca o andamento do conserto é o locador.');
        }

        DB::transaction(function () use ($maintenanceRequest, $status, $author, $lease, $isTenant): void {
            $affectedRows = MaintenanceRequest::query()
                ->whereKey($maintenanceRequest->id)
                ->when($isTenant, fn (Builder $query) => $query->where('status', MaintenanceStatus::Resolved))
                ->where('status', '!=', $status)
                ->update(['status' => $status, 'resolved_at' => $status === MaintenanceStatus::Resolved ? BusinessClock::now() : null]);
            if ($affectedRows === 0) {
                return;
            }

            $maintenanceRequest->messages()->create(['author_id' => $author->id, 'new_status' => $status, 'created_at' => BusinessClock::now()]);
            $this->auditLog->add($author, AuditAction::MaintenanceStatusChanged, $maintenanceRequest->id, $lease->landlord_id);
        }, 3);
    }

    /**
     * @throws MaintenanceException
     */
    private function body(string $body, bool $hasPhoto): string
    {
        $body = mb_trim($body);
        if (($body === '' && ! $hasPhoto) || mb_strlen($body) > self::MAX_BODY_LENGTH) {
            throw new MaintenanceException('Escreva a mensagem, com até '.self::MAX_BODY_LENGTH.' letras.');
        }

        return $body;
    }

    /**
     * @template TResult
     *
     * @param  callable(array<string, mixed>): TResult  $register
     * @return TResult
     *
     * @throws PhotoException
     * @throws Throwable
     */
    private function withPhoto(Lease $lease, ?string $photo, callable $register): mixed
    {
        if (is_null($photo)) {
            return $register([]);
        }

        return $this->photoStore->store("maintenance/{$lease->id}", $photo, fn (array $stored): mixed => $register([
            'photo_path' => $stored['path'],
            'photo_width' => $stored['width'],
            'photo_height' => $stored['height'],
        ]));
    }
}
