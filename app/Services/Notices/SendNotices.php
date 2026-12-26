<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Domain\NoticeKind;
use App\Mail\ChargeReminderMail;
use App\Mail\LeaseNoticeMail;
use App\Mail\PaymentReceivedMail;
use App\Models\Notice;
use App\Services\Billing\AmountDue;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Esvazia a caixa de saída.
 *
 * ponytail: se o processo morrer entre o servidor de e-mail aceitar e sent_at ser gravado, o aviso sai de
 * novo depois de RETRY_MINUTES. Perder um aviso seria pior que repetir um.
 */
final class SendNotices
{
    private const int RETRY_MINUTES = 10;

    private const int MAX_ATTEMPTS = 100;

    public function __construct(
        private readonly QueueNotice $queueNotice,
        private readonly AmountDue $amountDue,
    ) {}

    /**
     * @return array{sent: int, failed: int}
     */
    public function run(): array
    {
        $this->queueNotice->reminders();

        $result = ['sent' => 0, 'failed' => 0];
        foreach ($this->waiting()->lazyById(200) as $notice) {
            if (! $this->claim($notice)) {
                continue;
            }

            try {
                $result['sent'] += $this->send($notice);
            } catch (Throwable $exception) {
                $result['failed']++;
                Log::channel('payments')->error('[ERRO] o aviso não foi enviado e será tentado de novo', [
                    'exception' => $exception,
                    'notice_id' => $notice->id,
                    'attempts' => $notice->attempts + 1,
                ]);
            }
        }

        return $result;
    }

    /**
     * @return Builder<Notice>
     */
    private function waiting(): Builder
    {
        return Notice::query()
            ->waiting()
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn (Builder $query) => $query->whereNull('reserved_at')->orWhere('reserved_at', '<=', now()->subMinutes(self::RETRY_MINUTES)));
    }

    /**
     * Com dois agendadores ao mesmo tempo, só um passa e envia.
     */
    private function claim(Notice $notice): bool
    {
        return $this->waiting()->whereKey($notice->id)->increment('attempts', 1, ['reserved_at' => now()]) === 1;
    }

    private function send(Notice $notice): int
    {
        $mail = $this->mail($notice);
        if (is_null($mail)) {
            $notice->update(['discarded_at' => now()]);

            return 0;
        }

        Mail::to($notice->user()->firstOrFail())->send($mail);
        $notice->update(['sent_at' => now()]);

        return 1;
    }

    /**
     * Nulo quando o lembrete perdeu o sentido: a cobrança foi paga ou cancelada, o contrato acabou, o
     * dia dele passou ou a pessoa apagou a conta.
     */
    private function mail(Notice $notice): ?Mailable
    {
        if ($notice->user()->firstOrFail()->isDeleted()) {
            return null;
        }

        if (is_null($notice->charge_id)) {
            return new LeaseNoticeMail($notice->kind, $notice->lease()->with(['property', 'terms', 'openExitRequest'])->firstOrFail());
        }

        $charge = $notice->charge()->with('lease.property')->firstOrFail();
        if ($notice->kind === NoticeKind::PaymentReceived) {
            return new PaymentReceivedMail($notice->payment()->with('receipt')->firstOrFail(), $charge);
        }

        $isCurrent = $charge->status === ChargeStatus::Open
            && $charge->lease?->status === LeaseStatus::Active
            && $charge->reminderToday() === $notice->kind;

        return $isCurrent ? new ChargeReminderMail($notice->kind, $charge, $this->amountDue->on($charge, BusinessClock::today())) : null;
    }
}
