<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * O que um administrador pode fazer pelo locador. O valor é o nome da coluna em property_managers.
 */
enum ManagerPermission: string
{
    case Finances = 'can_view_finances';
    case Maintenance = 'can_handle_maintenance';
    case Leases = 'can_manage_leases';

    public function label(): string
    {
        return match ($this) {
            self::Finances => 'Financeiro',
            self::Maintenance => 'Chamados',
            self::Leases => 'Contratos',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Finances => 'Ver cobranças, pagamentos e recibos. Não dá baixa, não estorna e não vê a chave do Asaas.',
            self::Maintenance => 'Ver os chamados, responder e mudar o estado.',
            self::Leases => 'Montar, enviar, mudar e encerrar contratos, e montar vistorias. Não assina nem aceita por você.',
        };
    }
}
