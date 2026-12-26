<?php

declare(strict_types=1);

namespace App\Services\Leases;

use App\Domain\AdjustmentIndex;
use App\Domain\BillingMode;
use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\MaritalStatus;
use App\Domain\Money;
use App\Domain\Percent;
use App\Domain\PropertyRegime;
use App\Domain\SignatoryRole;
use Carbon\CarbonImmutable;

/**
 * O texto do contrato e do aditivo. Ele entra inteiro no conteúdo travado, então mudar este arquivo só muda
 * contrato novo.
 */
final class ContractTemplate
{
    public const string VERSION = 'residencial-2';

    public const string ADDENDUM_VERSION = 'aditivo-1';

    /**
     * @param  array<string, mixed>  $content  o conteúdo do contrato, ainda sem as cláusulas
     * @return array<int, array{title: string, text: string}>
     */
    public function clauses(array $content): array
    {
        return [
            [
                'title' => 'Imóvel e uso',
                'text' => "O locador aluga ao locatário o imóvel situado em {$content['property']['address']}, para moradia.",
            ],
            ['title' => 'Prazo', 'text' => $this->term($content)],
            ['title' => 'Valor', 'text' => $this->amounts($content)],
            ['title' => 'Vencimento', 'text' => $this->dueDate($content)],
            ...$this->lateFees($content),
            ['title' => 'Reajuste', 'text' => $this->adjustment($content)],
            ['title' => 'Garantia', 'text' => $this->guarantee($content)],
            ...$this->spouse($content),
            ['title' => 'Saída do locatário', 'text' => $this->exit($content)],
            [
                'title' => 'Despesas',
                'text' => 'O locatário paga o consumo de luz, gás, água e esgoto e as despesas ordinárias de condomínio (Lei 8.245/1991, art. 23, VIII e XII). As despesas extraordinárias de condomínio são do locador (art. 22, X).',
            ],
            [
                'title' => 'Conservação e devolução',
                'text' => 'O locatário repara os danos que ele ou quem ele receber causar e devolve o imóvel no estado em que o recebeu, salvo o desgaste do uso normal (Lei 8.245/1991, art. 23, III e V). O contrato termina com a entrega das chaves.',
            ],
            [
                'title' => 'Recibo',
                'text' => 'O locador entrega recibo com cada valor pago separado, sem recibo genérico (Lei 8.245/1991, art. 22, VI).',
            ],
            $this->electronicSignature('deste contrato'),
        ];
    }

    /**
     * @param  array{ends_on?: string, amounts?: array{starts_on: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int}, other?: string}  $changes
     * @return array<int, array{title: string, text: string}>
     */
    public function addendumClauses(array $changes): array
    {
        $clauses = [];
        if (isset($changes['ends_on'])) {
            $clauses[] = ['title' => 'Novo prazo', 'text' => 'O contrato passa a terminar em '.CarbonImmutable::parse($changes['ends_on'])->format('d/m/Y').'.'];
        }

        if (isset($changes['amounts'])) {
            $startsOn = CarbonImmutable::parse($changes['amounts']['starts_on'])->format('d/m/Y');
            $clauses[] = ['title' => 'Novos valores', 'text' => "A partir de {$startsOn}: {$this->amounts($changes['amounts'])} Cobrança já gerada não muda."];
        }

        if (isset($changes['other'])) {
            $clauses[] = ['title' => 'Outras mudanças', 'text' => $changes['other']];
        }

        return [
            ...$clauses,
            ['title' => 'O que não muda', 'text' => 'Continuam valendo todas as cláusulas do contrato original que este aditivo não muda.'],
            $this->electronicSignature('deste aditivo'),
        ];
    }

    /**
     * @return array{title: string, text: string}
     */
    private function electronicSignature(string $of): array
    {
        return [
            'title' => 'Assinatura eletrônica',
            'text' => "As partes admitem como forma de assinatura {$of} a assinatura eletrônica simples feita neste sistema, com a conta de cada uma, senha repetida e registro de data, hora, endereço IP e aparelho (Medida Provisória 2.200-2/2001, art. 10, § 2º). Ela não usa certificado ICP-Brasil.",
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function term(array $content): string
    {
        $startsOn = CarbonImmutable::parse($content['starts_on']);
        $endsOn = CarbonImmutable::parse($content['ends_on']);
        $afterTerm = LeaseRules::isLongTerm($startsOn, $endsOn)
            ? 'Se o locatário ficar no imóvel por mais de 30 dias depois do fim, sem oposição do locador, o contrato segue por prazo indeterminado (art. 46, § 1º).'
            : 'Se o locatário ficar no imóvel depois do fim, o contrato segue por prazo indeterminado, e o locador só o retoma nos casos do art. 47.';

        return "O aluguel começa em {$startsOn->format('d/m/Y')} e termina em {$endsOn->format('d/m/Y')}. Durante o prazo, o locador não pode retomar o imóvel (Lei 8.245/1991, art. 4º). {$afterTerm}";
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
            $fees[] = 'multa de '.Percent::format($content['fine_basis_points']).', uma vez, sobre o que ficou em aberto no vencimento';
        }
        if (($content['monthly_interest_basis_points'] ?? 0) > 0) {
            $fees[] = 'juros simples de '.Percent::format($content['monthly_interest_basis_points']).' ao mês, contados por dia (um trinta avos por dia) sobre o saldo em aberto';
        }

        return empty($fees) ? [] : [['title' => 'Atraso', 'text' => 'Em atraso, são devidos '.implode(' e ', $fees).'. Pagamento parcial abate primeiro os juros, depois a multa e por último o principal (Código Civil, art. 354).']];
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function adjustment(array $content): string
    {
        $index = AdjustmentIndex::from($content['adjustment_index'] ?? AdjustmentIndex::None->value);
        if ($index === AdjustmentIndex::None) {
            return 'O aluguel não tem reajuste por índice. Ele só muda por acordo entre as partes, em aditivo assinado (Lei 8.245/1991, art. 18).';
        }

        return "O aluguel é reajustado a cada 12 meses pela variação acumulada do {$index->label()} no período, nunca antes disso (Lei 10.192/2001, art. 2º, § 1º). "
            .($content['keeps_rent_on_negative_index'] ?? false ? 'Se o índice for negativo, o aluguel não diminui.' : 'Se o índice for negativo, o aluguel diminui na mesma proporção.');
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function guarantee(array $content): string
    {
        $single = 'É a única garantia deste contrato (Lei 8.245/1991, art. 37, parágrafo único).';

        return match (GuaranteeType::from($content['guarantee_type'])) {
            GuaranteeType::None => 'Este contrato não tem garantia.',
            GuaranteeType::Insurance => "Seguro de fiança locatícia, contratado à parte com uma seguradora. {$single}",
            GuaranteeType::Deposit => 'Caução em dinheiro de '.Money::format($content['deposit_cents'] ?? 0).", depositada em caderneta de poupança. O rendimento dela é do locatário (Lei 8.245/1991, art. 38, § 2º). {$single}",
            GuaranteeType::Guarantor => $this->guarantorClause($content)." {$single}",
        };
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function guarantorClause(array $content): string
    {
        $guarantor = $this->partyName($content, SignatoryRole::Guarantor);

        return is_null($guarantor)
            ? 'Fiança. O fiador ainda não aceitou o convite.'
            : "Fiança prestada por {$guarantor}, que responde pelas obrigações do locatário até a devolução do imóvel, inclusive em prazo indeterminado (Lei 8.245/1991, art. 39), e pode se desobrigar no caso do art. 40, X.";
    }

    /**
     * Com o cônjuge assinando, a autorização. Sem ele, a falta fica escrita, porque a fiança pode ser anulada.
     *
     * @param  array<string, mixed>  $content
     * @return array<int, array{title: string, text: string}>
     */
    private function spouse(array $content): array
    {
        if (! isset($content['guarantor'])) {
            return [];
        }

        $maritalStatus = MaritalStatus::from($content['guarantor']['marital_status']);
        $regime = PropertyRegime::tryFrom((string) $content['guarantor']['property_regime']);
        $statement = 'Estado civil que o fiador declara: '.mb_strtolower($maritalStatus->label()).(is_null($regime) ? '' : '. Regime de bens: '.mb_strtolower($regime->label())).'.';
        $spouse = $this->partyName($content, SignatoryRole::GuarantorSpouse);

        $authorization = match (true) {
            ! LeaseRules::needsSpouse($maritalStatus, $regime) => ' Com essa declaração, a fiança não depende de autorização de cônjuge (Código Civil, art. 1.647, III).',
            ! is_null($spouse) => " {$spouse}, cônjuge do fiador, autoriza esta fiança e assina só para isso, sem se tornar fiador (Código Civil, art. 1.647, III).",
            $content['guarantor']['is_spouse_waived'] => ' O cônjuge do fiador não autorizou esta fiança. As partes sabem que, sem a autorização exigida pelo Código Civil (art. 1.647, III), ela pode ser anulada (art. 1.649).',
            default => ' Falta a autorização do cônjuge (Código Civil, art. 1.647, III).',
        };

        return [['title' => 'Autorização do cônjuge do fiador', 'text' => $statement.$authorization]];
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function exit(array $content): string
    {
        $rents = $content['exit_fine_rents'] ?? 0;
        $fine = $rents === 0
            ? 'Durante o prazo, o locatário pode devolver o imóvel sem multa.'
            : "Durante o prazo, o locatário pode devolver o imóvel pagando multa de {$rents} ".($rents === 1 ? 'aluguel' : 'aluguéis').', reduzida na proporção do tempo já cumprido (Lei 8.245/1991, art. 4º). A multa é dispensada se o empregador o transferir para outra cidade e ele avisar por escrito 30 dias antes (parágrafo único).';

        return "{$fine} Em prazo indeterminado, basta avisar por escrito 30 dias antes; sem o aviso, o locador pode cobrar um mês de aluguel e encargos (art. 6º).";
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function partyName(array $content, SignatoryRole $role): ?string
    {
        foreach ($content['parties'] as $party) {
            if ($party['role'] === $role->value) {
                return "{$party['name']}, CPF {$party['cpf']}";
            }
        }

        return null;
    }
}
