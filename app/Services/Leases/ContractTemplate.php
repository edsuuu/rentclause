<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\BillingMode;
use App\Domain\GuaranteeType;
use App\Domain\Money;
use Carbon\CarbonImmutable;

/**
 * O texto do contrato. Ele entra inteiro no conteúdo travado, então mudar este arquivo só muda
 * contrato novo.
 */
final class ContractTemplate
{
    public const string VERSION = 'residencial-1';

    /**
     * @param  array<string, mixed>  $content  o conteúdo do contrato, ainda sem as cláusulas
     * @return array<int, array{title: string, text: string}>
     */
    public function clauses(array $content): array
    {
        $startsOn = CarbonImmutable::parse($content['starts_on'])->format('d/m/Y');
        $endsOn = CarbonImmutable::parse($content['ends_on'])->format('d/m/Y');

        return [
            [
                'title' => 'Imóvel e uso',
                'text' => "O locador aluga ao locatário o imóvel situado em {$content['property']['address']}, para moradia.",
            ],
            [
                'title' => 'Prazo',
                'text' => "O aluguel começa em {$startsOn} e termina em {$endsOn}. Durante o prazo, o locador não pode retomar o imóvel (Lei 8.245/1991, art. 4º).",
            ],
            ['title' => 'Valor', 'text' => $this->amounts($content)],
            ['title' => 'Vencimento', 'text' => $this->dueDate($content)],
            ...$this->lateFees($content),
            ['title' => 'Garantia', 'text' => $this->guarantee($content)],
            [
                'title' => 'Recibo',
                'text' => 'O locador entrega recibo com cada valor pago separado, sem recibo genérico (Lei 8.245/1991, art. 22, VI).',
            ],
            [
                'title' => 'Assinatura eletrônica',
                'text' => 'As partes admitem como forma de assinatura deste contrato a assinatura eletrônica simples feita neste sistema, com a conta de cada uma, senha repetida e registro de data, hora, endereço IP e aparelho (Medida Provisória 2.200-2/2001, art. 10, § 2º). Ela não usa certificado ICP-Brasil.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function amounts(array $content): string
    {
        $text = 'O aluguel é de '.Money::format($content['rent_cents']).' por mês.';
        if ($content['condo_fee_cents'] > 0) {
            $text .= ' Condomínio: '.Money::format($content['condo_fee_cents']).' por mês.';
        }
        if ($content['property_tax_cents'] > 0) {
            $text .= ' IPTU: '.Money::format($content['property_tax_cents']).' por mês.';
        }
        if ($content['discount_cents'] > 0) {
            $text .= ' Desconto: '.Money::format($content['discount_cents']).' por mês.';
        }

        return $text.' Mês incompleto, no começo ou no fim do contrato, é cobrado pelos dias de uso.';
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function dueDate(array $content): string
    {
        return BillingMode::from($content['billing_mode']) === BillingMode::Postpaid
            ? "O aluguel de cada mês vence no dia {$content['due_day']} do mês seguinte ao de uso. Se o mês não tiver esse dia, vence no último dia dele."
            : "O aluguel de cada mês vence no dia {$content['due_day']} do próprio mês de uso, e nunca antes do sexto dia útil, porque este contrato não tem garantia (Lei 8.245/1991, art. 42).";
    }

    /**
     * Sem multa nem juros combinados não há cláusula, e o atraso não acrescenta nada à cobrança.
     *
     * @param  array<string, mixed>  $content
     * @return array<int, array{title: string, text: string}>
     */
    private function lateFees(array $content): array
    {
        $fees = [];
        if (($content['fine_basis_points'] ?? 0) > 0) {
            $fees[] = 'multa de '.$this->percent($content['fine_basis_points']).', uma vez, sobre o que ficou em aberto no vencimento';
        }
        if (($content['monthly_interest_basis_points'] ?? 0) > 0) {
            $fees[] = 'juros simples de '.$this->percent($content['monthly_interest_basis_points']).' ao mês, contados por dia (um trinta avos por dia) sobre o saldo em aberto';
        }

        return empty($fees) ? [] : [['title' => 'Atraso', 'text' => 'Em atraso, são devidos '.implode(' e ', $fees).'. Pagamento parcial abate primeiro os juros, depois a multa e por último o principal (Código Civil, art. 354).']];
    }

    private function percent(int $basisPoints): string
    {
        return intdiv($basisPoints, 100).($basisPoints % 100 === 0 ? '' : ','.mb_rtrim(sprintf('%02d', $basisPoints % 100), '0')).'%';
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function guarantee(array $content): string
    {
        $guaranteeType = GuaranteeType::from($content['guarantee_type']);

        return $guaranteeType === GuaranteeType::None
            ? 'Este contrato não tem garantia.'
            : "A garantia deste contrato é: {$guaranteeType->label()}. É a única (Lei 8.245/1991, art. 37, parágrafo único).";
    }
}
