<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\Money;
use App\Domain\SettlementStatus;
use App\Exceptions\LeaseException;
use App\Livewire\Concerns\ReadsAmounts;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\SendSettlement;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * O acerto do lado do locador: ele informa reparos e a caução corrigida, vê a conta pronta e envia.
 */
final class Settlement extends Component
{
    use ReadsAmounts;

    #[Locked]
    public int $leaseId;

    public string $repairs = '';

    public string $repairsNote = '';

    public string $deposit = '';

    /**
     * @throws JsonException
     */
    public function mount(Lease $lease, SendSettlement $sendSettlement): void
    {
        Gate::authorize('settle', $lease);
        $this->leaseId = $lease->id;
        $this->deposit = $this->inputAmount($sendSettlement->originalDepositCents($lease));
    }

    /**
     * @throws JsonException
     */
    public function send(SendSettlement $sendSettlement): void
    {
        $this->validate([
            'repairs' => ['nullable', 'string', $this->moneyRule()],
            'repairsNote' => ['nullable', 'string', 'max:1000'],
            'deposit' => ['nullable', 'string', $this->moneyRule()],
        ]);

        /** @var User $user */
        $user = Auth::user();

        try {
            $sendSettlement->send($this->lease(), (int) Money::parse($this->repairs), $this->repairsNote, (int) Money::parse($this->deposit), $user);
        } catch (LeaseException $exception) {
            $this->addError('settlement', $exception->getMessage());

            return;
        }

        session()->flash('status', 'Acerto enviado. O locatário recebe o aviso por e-mail e pode aceitar ou contestar.');
        $this->redirectRoute('landlord.leases.settlement', $this->leaseId);
    }

    private function lease(): Lease
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('settle', $lease);

        return $lease;
    }

    /**
     * @throws JsonException
     */
    public function render(SendSettlement $sendSettlement): View
    {
        $lease = $this->lease();
        $settlement = $lease->settlement()->firstOrFail();
        $isAccepted = $settlement->status === SettlementStatus::Accepted;
        $originalDepositCents = $sendSettlement->originalDepositCents($lease);

        return view('livewire.landlord.leases.settlement', [
            'term' => $isAccepted ? $settlement->statement() : $sendSettlement->content(
                $lease,
                (int) Money::parse($this->repairs),
                $this->repairsNote,
                $originalDepositCents === 0 ? 0 : (int) Money::parse($this->deposit),
            ),
            'status' => $settlement->status->label(),
            'answerReason' => $settlement->answer_reason,
            'documentId' => $settlement->document_id,
            'canSend' => ! $isAccepted,
            'wasSent' => $settlement->status !== SettlementStatus::Open,
            'originalDeposit' => $originalDepositCents === 0 ? null : Money::format($originalDepositCents),
        ]);
    }
}
