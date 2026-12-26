<?php

declare(strict_types=1);

namespace App\Services\Managers;

use App\Domain\AuditAction;
use App\Domain\ManagerPermission;
use App\Exceptions\ManagerException;
use App\Models\PropertyManager;
use App\Models\User;
use App\Notifications\ManagerInvitation;
use App\Services\Access\AuditLog;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Quem ajuda o locador, e até onde. O convite não tem link secreto: só a conta com aquele e-mail confirmado o vê.
 *
 * ponytail: a permissão vale para todos os imóveis do locador. Se alguém precisar separar por imóvel, criar a
 * tabela de ligação e filtrar em User::landlordIdsFor().
 */
final class ManageManagers
{
    private const int MAX_EMAILS_PER_HOUR = 20;

    public function __construct(private readonly AuditLog $auditLog) {}

    /**
     * Convidar de novo quem já foi tirado pede outro aceite.
     *
     * @param  array<int, ManagerPermission>  $permissions
     *
     * @throws ManagerException
     */
    public function invite(User $landlord, string $email, array $permissions): PropertyManager
    {
        if ($email === $landlord->email) {
            throw new ManagerException('Convide outra pessoa: você já cuida dos seus imóveis.');
        }

        $columns = $this->columns($permissions);
        $key = "manager-invitations:{$landlord->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_EMAILS_PER_HOUR)) {
            throw new ManagerException('Você mandou muitos convites nesta hora. Tente de novo mais tarde.');
        }

        $manager = DB::transaction(function () use ($landlord, $email, $columns): PropertyManager {
            $manager = PropertyManager::query()->firstOrCreate(['landlord_id' => $landlord->id, 'email' => $email], $columns);
            if (! is_null($manager->accepted_at) && is_null($manager->revoked_at)) {
                throw new ManagerException('Esta pessoa já administra os seus imóveis. Mude as permissões dela na lista.');
            }

            $manager->update([...$columns, 'manager_id' => null, 'accepted_at' => null, 'revoked_at' => null]);
            $this->auditLog->add($landlord, AuditAction::ManagerInvited, $manager->id, $landlord->id);

            return $manager;
        }, 3);

        RateLimiter::hit($key, 3600);
        try {
            Notification::route('mail', $email)->notify(new ManagerInvitation($landlord->name, $manager->permissions()));
        } catch (Throwable $exception) {
            Log::channel('daily')->error('[ERRO] o e-mail do convite de administrador não saiu', ['exception' => $exception, 'property_manager_id' => $manager->id]);

            throw new ManagerException('O convite ficou guardado, mas o e-mail não saiu. Convide de novo em alguns minutos.', previous: $exception);
        }

        return $manager;
    }

    /**
     * @throws ManagerException
     */
    public function accept(PropertyManager $manager, User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            throw new ManagerException('Confirme o seu e-mail antes de aceitar.');
        }

        DB::transaction(function () use ($manager, $user): void {
            $affectedRows = PropertyManager::query()
                ->whereKey($manager->id)
                ->pending()
                ->where('email', $user->email)
                ->update(['manager_id' => $user->id, 'accepted_at' => BusinessClock::now()]);
            if ($affectedRows === 0) {
                throw new ManagerException('Este convite não vale mais.');
            }

            $this->auditLog->add($user, AuditAction::ManagerAccepted, $manager->id, $manager->landlord_id);
        }, 3);
    }

    /**
     * @param  array<int, ManagerPermission>  $permissions
     *
     * @throws ManagerException
     */
    public function change(PropertyManager $manager, array $permissions, User $landlord): void
    {
        $columns = $this->columns($permissions);
        DB::transaction(function () use ($manager, $columns, $landlord): void {
            $affectedRows = PropertyManager::query()->whereKey($manager->id)->where('landlord_id', $landlord->id)->whereNull('revoked_at')->update($columns);
            if ($affectedRows === 0) {
                throw new ManagerException('Esta pessoa não administra mais os seus imóveis.');
            }

            $this->auditLog->add($landlord, AuditAction::ManagerChanged, $manager->id, $landlord->id);
        }, 3);
    }

    /**
     * Vale na próxima página que a pessoa abrir. Serve aos dois lados: o locador tira, o administrador sai ou recusa.
     */
    public function revoke(PropertyManager $manager, User $actor): void
    {
        DB::transaction(function () use ($manager, $actor): void {
            $affectedRows = PropertyManager::query()
                ->whereKey($manager->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => BusinessClock::now()]);
            if ($affectedRows === 1) {
                $this->auditLog->add($actor, AuditAction::ManagerRevoked, $manager->id, $manager->landlord_id);
            }
        }, 3);
    }

    /**
     * @param  array<int, ManagerPermission>  $permissions
     * @return array<string, bool>
     *
     * @throws ManagerException
     */
    private function columns(array $permissions): array
    {
        if (empty($permissions)) {
            throw new ManagerException('Escolha pelo menos uma permissão.');
        }

        $columns = [];
        foreach (ManagerPermission::cases() as $permission) {
            $columns[$permission->value] = in_array($permission, $permissions, true);
        }

        return $columns;
    }
}
