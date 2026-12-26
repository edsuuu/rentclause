<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Exceptions\PaymentException;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Support\Str;
use SensitiveParameter;

final class ConnectPaymentAccount
{
    /**
     * Guarda a chave cifrada e devolve o token que o locador cola no cadastro de aviso do provedor. Ele
     * aparece esta vez só: aqui fica o hash. Ligar de novo troca os dois.
     *
     * @throws PaymentException
     */
    public function connect(User $landlord, #[SensitiveParameter] string $apiKey): string
    {
        $apiKey = mb_trim($apiKey);
        if ($apiKey === '' || preg_match('/^[\x21-\x7E]+$/', $apiKey) !== 1) {
            throw new PaymentException('Cole a chave da API como o provedor mostra.');
        }

        $webhookToken = Str::random(48);
        PaymentAccount::query()->updateOrCreate(
            ['landlord_id' => $landlord->id],
            ['api_key' => $apiKey, 'webhook_token_hash' => hash('sha256', $webhookToken)],
        );

        return $webhookToken;
    }
}
