<?php

declare(strict_types=1);

namespace App\Domain;

enum NoticeKind: string
{
    case DueSoon = 'due-5';
    case DueToday = 'due-0';
    case OneDayLate = 'due+1';
    case OneWeekLate = 'due+7';
    case PaymentReceived = 'received';
    case AdjustmentDue = 'adjustment';
    case RentAdjusted = 'adjusted';
    case ExitRequested = 'exit';
    case VersionDeclined = 'declined';
    case LeaseEnded = 'ended';
    case SettlementSent = 'settlement';

    /** A régua vai de 5 dias antes a 13 dias depois do vencimento. */
    public const int FIRST_DAY = 5;

    public const int LAST_DAY = 13;

    /**
     * O passo da régua para quem está a $days do vencimento (negativo é antes). Cada passo tem folga, para
     * o dia em que o agendador não rodou não engolir o aviso.
     */
    public static function reminderFor(int $days): ?self
    {
        return match (true) {
            $days >= -self::FIRST_DAY && $days < 0 => self::DueSoon,
            $days === 0 => self::DueToday,
            $days >= 1 && $days < 7 => self::OneDayLate,
            $days >= 7 && $days <= self::LAST_DAY => self::OneWeekLate,
            default => null,
        };
    }
}
