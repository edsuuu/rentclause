<?php

declare(strict_types=1);

namespace App\View\Components\Layouts;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

/**
 * A moldura das duas áreas. A troca de área só aparece para quem é locador e locatário.
 */
final class Area extends Component
{
    private const array LANDLORD_LINKS = [
        ['landlord.dashboard', 'Painel', 'house', 'landlord.dashboard'],
        ['landlord.properties.index', 'Imóveis', 'key-round', 'landlord.properties.*'],
        ['landlord.leases.index', 'Contratos', 'file-text', 'landlord.leases.*'],
        ['landlord.charges', 'Cobranças', 'wallet', 'landlord.charges'],
        ['landlord.receipts', 'Recibos', 'receipt', 'landlord.receipts'],
        ['landlord.inspections', 'Vistorias', 'camera', 'landlord.inspections'],
        ['landlord.maintenance', 'Chamados', 'wrench', 'landlord.maintenance'],
        ['landlord.managers', 'Administradores', 'users', 'landlord.managers'],
    ];

    private const array TENANT_LINKS = [
        ['tenant.dashboard', 'Aluguel', 'key-round', 'tenant.dashboard'],
        ['tenant.receipts', 'Recibos', 'receipt', 'tenant.receipts'],
        ['tenant.leases.index', 'Contratos', 'file-text', 'tenant.leases.*'],
        ['tenant.maintenance', 'Chamados', 'wrench', 'tenant.maintenance'],
    ];

    private const array TENANT_MORE_LINKS = [
        ['tenant.charges', 'Histórico', 'clock', 'tenant.charges'],
        ['tenant.inspections', 'Vistorias', 'camera', 'tenant.inspections'],
        ['tenant.exit', 'Pedido de saída', 'door-open', 'tenant.exit'],
    ];

    public function __construct(public string $title, public string $area) {}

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
        $links = [[$isLandlord ? 'landlord.account' : 'tenant.account', 'Conta', 'user', '*.account']];

        if ($isLandlord && ($user->isTenant() || $user->isInvited())) {
            array_unshift($links, ['tenant.dashboard', 'Ir para a área do locatário', 'arrow-left-right', 'tenant.dashboard']);
        }

        if (! $isLandlord) {
            array_unshift($links, $user->isLandlord()
                ? ['landlord.dashboard', 'Ir para a área do locador', 'arrow-left-right', 'landlord.dashboard']
                : ['landlord.dashboard', 'Tenho imóvel para alugar', 'plus', 'landlord.dashboard']);
        }

        return $links;
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $isLandlord = $this->area === 'landlord';

        return view('components.layouts.area', [
            'isLandlord' => $isLandlord,
            'homeUrl' => route($isLandlord ? 'landlord.dashboard' : 'tenant.dashboard'),
            'links' => $this->links($isLandlord ? self::LANDLORD_LINKS : self::TENANT_LINKS),
            'moreLinks' => $this->links($isLandlord ? [] : self::TENANT_MORE_LINKS),
            'accountLinks' => $this->links($this->accountLinks($user, $isLandlord)),
            'personName' => $user->name,
        ]);
    }
}
