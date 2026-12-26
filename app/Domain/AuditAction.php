<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * O que fica gravado em audit_log. O rótulo completa a frase "Fulano ...".
 */
enum AuditAction: string
{
    case ManagerInvited = 'manager_invited';
    case ManagerAccepted = 'manager_accepted';
    case ManagerChanged = 'manager_changed';
    case ManagerRevoked = 'manager_revoked';
    case LeaseSent = 'lease_sent';
    case LeaseVersionCanceled = 'lease_version_canceled';
    case LeaseAdjusted = 'lease_adjusted';
    case LeaseEnded = 'lease_ended';
    case SettlementSent = 'settlement_sent';
    case PaymentRecorded = 'payment_recorded';
    case PaymentRefunded = 'payment_refunded';
    case ChargeCanceled = 'charge_canceled';
    case PaymentAccountConnected = 'payment_account_connected';
    case InspectionAccepted = 'inspection_accepted';
    case MaintenanceStatusChanged = 'maintenance_status_changed';
    case AccountDeleted = 'account_deleted';

    public function label(): string
    {
        return match ($this) {
            self::ManagerInvited => 'convidou um administrador',
            self::ManagerAccepted => 'aceitou administrar os seus imóveis',
            self::ManagerChanged => 'mudou as permissões de um administrador',
            self::ManagerRevoked => 'encerrou uma administração',
            self::LeaseSent => 'enviou um contrato para assinatura',
            self::LeaseVersionCanceled => 'cancelou o envio de um contrato',
            self::LeaseAdjusted => 'reajustou um aluguel',
            self::LeaseEnded => 'encerrou um contrato',
            self::SettlementSent => 'enviou um acerto final',
            self::PaymentRecorded => 'deu baixa manual em uma cobrança',
            self::PaymentRefunded => 'estornou um pagamento',
            self::ChargeCanceled => 'cancelou uma cobrança',
            self::PaymentAccountConnected => 'ligou a conta de recebimento',
            self::InspectionAccepted => 'aceitou uma vistoria',
            self::MaintenanceStatusChanged => 'mudou o estado de um chamado',
            self::AccountDeleted => 'apagou a própria conta',
        };
    }
}
