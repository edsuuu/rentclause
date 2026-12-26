<?php

declare(strict_types=1);

namespace App\View\Components\Layouts;

use App\Domain\ManagerPermission;
use App\Models\Consent;
use App\Models\User;
use App\Services\Privacy\RecordConsent;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

/**
 * A moldura das áreas do locador, do locatário e do fiador. A troca só aparece para quem está em mais de uma.
 */
final class Area extends Component
{
    private const array LANDLORD_LINKS = [
        ['landlord.dashboard', 'Painel', 'house', 'landlord.dashboard'],
        ['landlord.properties.index', 'Imóveis', 'key-round', 'landlord.properties.*'],
        ['landlord.leases.index', 'Contratos', 'file-text', 'landlord.leases.*'],
        ['landlord.charges', 'Cobranças', 'wallet', 'landlord.charges*'],
        ['landlord.receipts', 'Recibos', 'receipt', 'landlord.receipts'],
        ['landlord.inspections', 'Vistorias', 'camera', 'landlord.inspections*'],
        ['landlord.maintenance', 'Chamados', 'wrench', 'landlord.maintenance*'],
        ['landlord.managers', 'Administradores', 'users', 'landlord.managers'],
    ];

    /** Quem só administra vê o que lhe deram. O que falta aqui é só do dono dos imóveis. */
    private const array MANAGER_LINKS = [
        'landlord.dashboard' => null,
        'landlord.leases.index' => ManagerPermission::Leases,
        'landlord.charges' => ManagerPermission::Finances,
        'landlord.receipts' => ManagerPermission::Finances,
        'landlord.inspections' => ManagerPermission::Leases,
        'landlord.maintenance' => ManagerPermission::Maintenance,
        'landlord.managers' => null,
    ];

    private const array TENANT_LINKS = [
        ['tenant.dashboard', 'Aluguel', 'key-round', 'tenant.dashboard'],
        ['tenant.receipts', 'Recibos', 'receipt', 'tenant.receipts'],
        ['tenant.leases.index', 'Contratos', 'file-text', 'tenant.leases.*'],
        ['tenant.maintenance', 'Chamados', 'wrench', 'tenant.maintenance*'],
    ];

    private const array TENANT_MORE_LINKS = [
        ['tenant.charges', 'Histórico', 'clock', 'tenant.charges*'],
        ['tenant.inspections', 'Vistorias', 'camera', 'tenant.inspections*'],
        ['tenant.exit', 'Pedido de saída', 'door-open', 'tenant.exit'],
    ];

    private const array GUARANTOR_LINKS = [
        ['guarantor.leases.index', 'Contratos como fiador', 'file-text', 'guarantor.leases.*'],
    ];

    public function __construct(public string $title, public string $area) {}

    /**
     * @return array<int, array{string, string, string, string}>
     */
    private function landlordLinks(User $user): array
    {
        $permissions = $user->managerPermissions();
        if (empty($permissions) || $user->isLandlord()) {
            return self::LANDLORD_LINKS;
        }

        return array_values(array_filter(self::LANDLORD_LINKS, fn (array $link): bool => array_key_exists($link[0], self::MANAGER_LINKS)
            && (is_null(self::MANAGER_LINKS[$link[0]]) || in_array(self::MANAGER_LINKS[$link[0]], $permissions, true))));
    }

    /**
     * @param  array<int, array{string, string, string, string}>  $links
     * @return array<int, array{url: string, label: string, icon: string, isCurrent: bool}>
     */
    private function links(array $links): array
    {
        return array_map(fn (array $link): array => [
            'url' => route($link[0]),
            'label' => $link[1],
            'icon' => "icon.{$link[2]}",
            'isCurrent' => request()->routeIs($link[3]),
        ], $links);
    }

    /**
     * @return array<int, array{string, string, string, string}>
     */
    private function accountLinks(User $user, bool $isLandlord): array
    {
        $isOnLandlordSide = $user->isLandlord() || ! empty($user->managerPermissions());
        if ($this->area === 'guarantor') {
            return array_values(array_filter([
                $user->isTenant() || $user->isInvited() ? ['tenant.dashboard', 'Ir para a área do locatário', 'arrow-left-right', 'tenant.dashboard'] : null,
                $isOnLandlordSide ? ['landlord.dashboard', 'Ir para a área do locador', 'arrow-left-right', 'landlord.dashboard'] : null,
                ['guarantor.account', 'Conta', 'user', '*.account'],
            ]));
        }

        $links = [[$isLandlord ? 'landlord.account' : 'tenant.account', 'Conta', 'user', '*.account']];

        if ($isLandlord && ($user->isTenant() || $user->isInvited())) {
            array_unshift($links, ['tenant.dashboard', 'Ir para a área do locatário', 'arrow-left-right', 'tenant.dashboard']);
        }

        if (! $isLandlord) {
            array_unshift($links, $isOnLandlordSide
                ? ['landlord.dashboard', 'Ir para a área do locador', 'arrow-left-right', 'landlord.dashboard']
                : ['landlord.dashboard', 'Tenho imóvel para alugar', 'plus', 'landlord.dashboard']);
        }

        return $user->isGuarantor() ? [...self::GUARANTOR_LINKS, ...$links] : $links;
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $isLandlord = $this->area === 'landlord';

        return view('components.layouts.area', [
            'isLandlord' => $isLandlord,
            'hasTabs' => $this->area === 'tenant',
            'homeUrl' => route(match ($this->area) {
                'landlord' => 'landlord.dashboard',
                'guarantor' => 'guarantor.leases.index',
                default => 'tenant.dashboard',
            }),
            'links' => $this->links(match ($this->area) {
                'landlord' => $this->landlordLinks($user),
                'guarantor' => self::GUARANTOR_LINKS,
                default => self::TENANT_LINKS,
            }),
            'moreLinks' => $this->links($this->area === 'tenant' ? self::TENANT_MORE_LINKS : []),
            'accountLinks' => $this->links($this->accountLinks($user, $isLandlord)),
            'accountUrl' => route("{$this->area}.account"),
            'needsConsent' => Consent::query()->where('user_id', $user->id)->where('text_version', RecordConsent::currentVersion())->doesntExist(),
        ]);
    }
}
