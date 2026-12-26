<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Money;
use App\Domain\PaymentRequestStatus;
use App\Gateways\FakeGateway;
use App\Gateways\ProviderPayment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use JsonException;

/**
 * A página do provedor simulado, no lugar do aplicativo do banco. Quem tem o endereço, abre.
 */
final class SimulatorController
{
    public function show(FakeGateway $gateway, string $providerPaymentId): View
    {
        $providerPayment = $this->providerPayment($gateway, $providerPaymentId);

        return view('simulator', [
            'providerPaymentId' => $providerPayment->id,
            'amount' => Money::format($providerPayment->amountCents),
            'isActive' => $providerPayment->status === PaymentRequestStatus::Active,
            'isPaid' => $providerPayment->status === PaymentRequestStatus::Paid,
        ]);
    }

    /**
     * O aviso é entregue por dentro da aplicação: o servidor embutido do PHP atende um pedido por vez e
     * travaria se chamasse a si mesmo pela rede.
     *
     * @throws JsonException
     */
    public function pay(FakeGateway $gateway, string $providerPaymentId): RedirectResponse
    {
        $providerPayment = $this->providerPayment($gateway, $providerPaymentId);
        $response = redirect()->route('simulator.show', $providerPayment->id);

        if (! $gateway->pay($providerPayment->id)) {
            return $response->withErrors(['payment' => 'Este Pix já foi pago ou venceu.']);
        }

        foreach ($gateway->notices($providerPayment->id) as $notice) {
            $delivery = app()->call(WebhookController::class, ['request' => $notice]);
            if ($delivery->getStatusCode() !== 200) {
                return $response->withErrors(['payment' => 'O pagamento foi feito, mas o aviso não foi processado.']);
            }
        }

        return $response;
    }

    private function providerPayment(FakeGateway $gateway, string $providerPaymentId): ProviderPayment
    {
        abort_unless(config('rentclause.payment.provider') === 'fake', 404);

        return $gateway->find($providerPaymentId) ?? abort(404);
    }
}
