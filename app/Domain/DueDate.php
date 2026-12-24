<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final class DueDate
{
    private const int FIRST_ALLOWED_BUSINESS_DAY = 6;

    /**
     * Pós-pago vence no mês seguinte ao de uso. Pré-pago vence no próprio mês, nunca antes do sexto dia
     * útil (Lei 8.245/1991, arts. 20 e 42).
     */
    public static function for(Competence $competence, BillingMode $billingMode, int $dueDay, BusinessDays $businessDays): DateTimeImmutable
    {
        if ($billingMode === BillingMode::Postpaid) {
            return $competence->next()->day($dueDay);
        }

        return max($competence->day($dueDay), $businessDays->nth(self::FIRST_ALLOWED_BUSINESS_DAY, $competence));
    }
}
