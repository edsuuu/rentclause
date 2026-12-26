<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Notices\SendNotices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notices:send')]
#[Description('Enfileira os lembretes do dia e envia os e-mails que esperam. Rodar de novo não repete aviso.')]
final class SendNoticesCommand extends Command
{
    public function handle(SendNotices $sendNotices): int
    {
        $result = $sendNotices->run();
        $this->info("Avisos enviados: {$result['sent']}. Com falha: {$result['failed']}.");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
