<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Billing;

use App\Exceptions\PaymentException;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Services\Billing\ConnectPaymentAccount;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A conta do Asaas do próprio locador. A chave entra, é cifrada e não volta mais para a tela.
 */
final class Account extends Component
{
    public string $apiKey = '';

    /** Aparece uma vez, logo depois de ligar: no banco fica só o hash. */
    #[Locked]
    public string $webhookToken = '';

    public function connect(ConnectPaymentAccount $connectPaymentAccount): void
    {
        $this->validate(['apiKey' => ['required', 'string', 'max:500']]);

        /** @var User $user */
        $user = Auth::user();

        try {
            $this->webhookToken = $connectPaymentAccount->connect($user, $this->apiKey);
        } catch (PaymentException $exception) {
            $this->addError('apiKey', $exception->getMessage());
        } finally {
            $this->reset('apiKey');
        }
    }

    public function render(): View
    {
        $account = PaymentAccount::query()->where('landlord_id', Auth::id())->first();

        return view('livewire.landlord.billing.account', [
            'isSimulated' => config('rentclause.payment.provider') === 'fake',
            'connectedOn' => $account?->updated_at?->toImmutable()->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
            'webhookUrl' => route('webhooks.payments'),
        ]);
    }
}
