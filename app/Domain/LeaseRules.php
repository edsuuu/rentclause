<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Recusa a cláusula contrária à lei. A mensagem sempre cita o artigo.
 */
final class LeaseRules
{
    /**
     * @throws LeaseRuleViolation
     */
    public static function assertBillingMode(BillingMode $billingMode, GuaranteeType $guaranteeType): void
    {
        if ($billingMode === BillingMode::Prepaid && $guaranteeType !== GuaranteeType::None) {
            throw new LeaseRuleViolation('Com garantia, o aluguel não pode ser cobrado antes de o mês terminar (Lei 8.245/1991, arts. 20 e 43, III). O vencimento no próprio mês só vale em contrato sem garantia (art. 42).');
        }
    }
}
