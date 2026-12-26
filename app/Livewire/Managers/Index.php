<?php

declare(strict_types=1);

namespace App\Livewire\Managers;

use App\Domain\ManagerPermission;
use App\Exceptions\ManagerException;
use App\Models\AuditEntry;
use App\Models\PropertyManager;
use App\Models\User;
use App\Services\Managers\ManageManagers;
use App\Support\BusinessClock;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Quem ajuda o locador e o que cada um pode. Do outro lado, os convites que a pessoa recebeu.
 */
final class Index extends Component
{
    private const int LISTED_ENTRIES = 30;

    public string $email = '';

    /** @var array<int, string> */
    public array $permissions = [];

    /** @var array<int, array<int, string>> */
    public array $granted = [];

    public string $notice = '';

    public function mount(): void
    {
        foreach ($this->user()->managers()->whereNull('revoked_at')->get() as $manager) {
            $this->granted[$manager->id] = array_map(fn (ManagerPermission $permission): string => $permission->value, $manager->permissions());
        }
    }

    public function invite(ManageManagers $manageManagers): void
    {
        $this->email = mb_strtolower(mb_trim($this->email));
        $this->validate(['email' => ['required', 'email', 'max:255']]);
        $this->attempt('permissions', function () use ($manageManagers): string {
            $manager = $manageManagers->invite($this->user(), $this->email, $this->chosen($this->permissions));
            $this->granted[$manager->id] = $this->permissions;
            $this->reset('email', 'permissions');

            return "Convite enviado para {$manager->email}. A pessoa entra com este e-mail e aceita em Administradores.";
        });
    }

    public function change(int $managerId, ManageManagers $manageManagers): void
    {
        $this->attempt("granted.{$managerId}", function () use ($managerId, $manageManagers): string {
            $manager = $this->ownManager($managerId);
            $manageManagers->change($manager, $this->chosen($this->granted[$managerId] ?? []), $this->user());

            return "Permissões de {$manager->email} mudadas. Já valem.";
        });
    }

    public function revoke(int $managerId, ManageManagers $manageManagers): void
    {
        $this->attempt("granted.{$managerId}", function () use ($managerId, $manageManagers): string {
            $manager = $this->ownManager($managerId);
            $manageManagers->revoke($manager, $this->user());

            return "{$manager->email} não tem mais acesso aos seus imóveis.";
        });
    }

    public function accept(int $managerId, ManageManagers $manageManagers): void
    {
        $this->attempt('offer', function () use ($managerId, $manageManagers): string {
            $manager = PropertyManager::query()->offeredTo($this->user())->findOrFail($managerId);
            $manageManagers->accept($manager, $this->user());

            return 'Convite aceito. O que você pode ver já está no menu.';
        });
    }

    /**
     * Recusar o convite e sair da administração são a mesma coisa.
     */
    public function leave(int $managerId, ManageManagers $manageManagers): void
    {
        $this->attempt('offer', function () use ($managerId, $manageManagers): string {
            $user = $this->user();
            $manager = PropertyManager::query()->offeredTo($user)->find($managerId)
                ?? PropertyManager::query()->active()->where('manager_id', $user->id)->findOrFail($managerId);
            $manageManagers->revoke($manager, $user);

            return 'Pronto. Você não administra os imóveis desta pessoa.';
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
        } catch (ManagerException $exception) {
            $this->addError($field, $exception->getMessage());
        }
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, ManagerPermission>
     */
    private function chosen(array $values): array
    {
        return array_values(array_filter(ManagerPermission::cases(), fn (ManagerPermission $permission): bool => in_array($permission->value, $values, true)));
    }

    private function ownManager(int $managerId): PropertyManager
    {
        /** @var PropertyManager $manager */
        $manager = $this->user()->managers()->whereNull('revoked_at')->findOrFail($managerId);

        return $manager;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function administration(PropertyManager $manager): array
    {
        return [
            'id' => $manager->id,
            'landlord' => $manager->landlord?->name,
            'permissions' => implode(', ', array_map(fn (ManagerPermission $permission): string => $permission->label(), $manager->permissions())),
        ];
    }

    public function render(): View
    {
        $user = $this->user();
        $administrations = PropertyManager::query()->active()->where('manager_id', $user->id)->with('landlord')->get();

        return view('livewire.managers.index', [
            'canInvite' => $user->isLandlord() || $administrations->isEmpty(),
            'options' => array_map(fn (ManagerPermission $permission): array => [
                'value' => $permission->value,
                'label' => $permission->label(),
                'description' => $permission->description(),
            ], ManagerPermission::cases()),
            'managers' => $user->managers()->whereNull('revoked_at')->with('manager')->get()->map(fn (PropertyManager $manager): array => [
                'id' => $manager->id,
                'email' => $manager->email,
                'name' => $manager->manager?->name,
                'since' => $manager->accepted_at?->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
            ])->all(),
            'offers' => PropertyManager::query()->offeredTo($user)->with('landlord')->get()->map($this->administration(...))->all(),
            'administrations' => $administrations->map($this->administration(...))->all(),
            'entries' => AuditEntry::query()->where('landlord_id', $user->id)->where('actor_id', '!=', $user->id)->with('actor')
                ->latest('id')->limit(self::LISTED_ENTRIES)->get()
                ->map(fn (AuditEntry $entry): array => [
                    'id' => $entry->id,
                    'text' => "{$entry->actor?->name} {$entry->action->label()}",
                    'at' => $entry->created_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
                ])->all(),
        ]);
    }
}
