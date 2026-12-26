<?php

declare(strict_types=1);

return [

    'payment' => [
        // fake: pagamento simulado, nada é cobrado.
        'provider' => env('PAYMENT_PROVIDER', 'fake'),
        'webhooks_per_minute' => (int) env('WEBHOOKS_PER_MINUTE', 600),

        // Depois deste tempo, outra chamada assume a emissão sem resposta. Precisa ser maior que a soma dos
        // tempos limite das chamadas ao provedor, ou as duas criariam o pagamento.
        'reservation_seconds' => 60,

        'fake' => [
            'webhook_tolerance_seconds' => 300,

            // normal, dropped (paga e derruba o aviso) ou out-of-order (avisos fora de ordem).
            'notices' => env('FAKE_NOTICES', 'normal'),
        ],

        // Só com PAYMENT_PROVIDER=asaas. A chave de cada locador fica cifrada em payment_accounts.
        'asaas' => [
            'url' => env('ASAAS_URL'),
            'user_agent' => env('ASAAS_USER_AGENT'),
            'timeout_seconds' => 8,
        ],
    ],

    'device_token_days' => 90,

    'privacy' => [
        // Mudou resources/views/privacy.blade.php, mude a versão: a tela Conta pede o aceite do texto novo.
        'text_version' => '2026-12-26',

        // Por quanto tempo contrato, recibo, vistoria e chamado ficam depois do fim do contrato. É o prazo para
        // cobrar dívida escrita (Código Civil, art. 206, § 5º, I).
        'retention_years' => 5,
    ],

    /*
     * Dias que não contam para o sexto dia útil (Lei 8.245/1991, art. 42). "MM-DD" vale todo ano e
     * "AAAA-MM-DD" vale uma vez. Acrescente aqui os feriados do seu estado e da sua cidade.
     */
    'holidays' => [
        '01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25',

        // ponytail: Sexta-Feira Santa listada até 2040; depois disso, acrescentar os anos seguintes.
        '2026-04-03',
        '2027-03-26',
        '2028-04-14',
        '2029-03-30',
        '2030-04-19',
        '2031-04-11',
        '2032-03-26',
        '2033-04-15',
        '2034-04-07',
        '2035-03-23',
        '2036-04-11',
        '2037-04-03',
        '2038-04-23',
        '2039-04-08',
        '2040-03-30',
    ],

];
