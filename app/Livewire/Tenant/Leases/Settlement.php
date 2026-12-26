<?php

declare(strict_types=1);

namespace App\Livewire\Tenant\Leases;

use App\Domain\SettlementStatus;
use App\Exceptions\LeaseException;
use App\Models\Lease;
use App\Models\Settlement as SettlementModel;
use App\Models\User;
use App\Services\Leases\AnswerSettlement;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * O acerto do lado do locatário: ler a conta e aceitar ou contestar.
 */
final class Settlement extends Component
{
    #[Locked]
    public int $leaseId;

    /** A conta que está na tela da pessoa. Se o locador reenviar, a resposta a esta não vale. */
    #[Locked]
    public string $contentSha256 = '';

    public string $reason = '';

    public function mount(Lease $lease): void
    {
        Gate::authorize('answerSettlement', $lease);
        $this->leaseId = $lease->id;
        $this->contentSha256 = (string) $this->settlement()->content_sha256;
    }

    public function accept(AnswerSettlement $answerSettlement): void
    {
        $this->answer(fn (SettlementModel $settlement, User $user) => $answerSettlement->accept($settlement, $this->contentSha256, $user), 'Acerto aceito.');
    }

    public function dispute(AnswerSettlement $answerSettlement): void
    {
        $this->answer(fn (SettlementModel $settlement, User $user) => $answerSettlement->dispute($settlement, $this->contentSha256, $this->reason, $user), 'Contestação guardada. O locador vê o motivo e pode enviar outra conta.');
    }

    /**
     * @param  callable(SettlementModel, User): void  $answer
     */
    private function answer(callable $answer, string $message): void
    {
        /** @var User $user */
        $user = Auth::user();

        try {
            $answer($this->settlement(), $user);
        } catch (LeaseException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        session()->flash('status', $message);
        $this->redirectRoute('tenant.leases.settlement', $this->leaseId);
    }

    private function settlement(): SettlementModel
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('answerSettlement', $lease);

        return $lease->settlement()->firstOrFail();
    }

    /**
     * @throws JsonException
     */
    public function render(): View
    {
        $settlement = $this->settlement();

        return view('livewire.tenant.leases.settlement', [
            'term' => $settlement->statement(),
            'status' => $settlement->status->label(),
            'answerReason' => $settlement->answer_reason,
            'documentId' => $settlement->document_id,
            'canAnswer' => in_array($settlement->status, [SettlementStatus::Unanswered, SettlementStatus::Disputed], true),
            'leaseId' => $this->leaseId,
        ]);
    }
}
