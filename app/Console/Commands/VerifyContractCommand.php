<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Lease;
use App\Services\Leases\VerifyLease;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use JsonException;

#[Signature('contracts:verify {lease : O número do contrato}')]
#[Description('Confere o conteúdo, as assinaturas e os arquivos de um contrato com os hashes gravados.')]
final class VerifyContractCommand extends Command
{
    /**
     * @throws JsonException
     */
    public function handle(VerifyLease $verifyLease): int
    {
        $lease = Lease::query()->find((int) $this->argument('lease'));
        if (is_null($lease)) {
            $this->error('Contrato não encontrado.');

            return self::FAILURE;
        }

        $results = $verifyLease->verify($lease);
        if (empty($results)) {
            $this->warn("O contrato {$lease->id} ainda não foi enviado para assinatura: não há o que conferir.");

            return self::FAILURE;
        }

        $failures = 0;
        foreach ($results as $result) {
            $failures += $result['is_ok'] ? 0 : 1;
            $line = "{$result['subject']}: {$result['check']}";
            $result['is_ok'] ? $this->line("  ok     {$line}") : $this->error("  FALHA  {$line}");
        }

        if ($failures > 0) {
            $this->error("Contrato {$lease->id}: {$failures} de ".count($results).' conferências falharam.');

            return self::FAILURE;
        }

        $this->info("Contrato {$lease->id}: ".count($results).' conferências, todas certas.');

        return self::SUCCESS;
    }
}
