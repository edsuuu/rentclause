<div class="split">
    <div class="stack">
        <p class="notice">O dinheiro do aluguel vai direto para a sua conta no Asaas. O {{ config('app.name') }} não recebe, não guarda e não transfere nada.</p>
        @if ($isSimulated)
            <div class="simulated">
                <p>Este sistema está no modo simulado: a chave fica guardada, mas nenhuma cobrança de verdade é criada.</p>
            </div>
        @endif

        @if ($webhookToken !== '')
            <section class="call" data-testid="webhook-token">
                <h2>Falta avisar o Asaas</h2>
                <p>No Asaas, em Integrações, crie um webhook com este endereço e este token. O token aparece só agora: se perder, ligue a conta de novo.</p>
                <p><strong>Endereço</strong> <span class="hash">{{ $webhookUrl }}</span></p>
                <p><strong>Token</strong> <span class="hash">{{ $webhookToken }}</span></p>
            </section>
        @endif

        <form class="stack-tight" wire:submit="connect" wire:cloak>
            <h2>{{ is_null($connectedOn) ? 'Ligar a conta' : 'Trocar a chave' }}</h2>
            <p>A chave é guardada cifrada e não aparece mais, nem para você.</p>
            <x-ui.field name="apiKey" label="Chave da API do Asaas" type="password" autocomplete="off" maxlength="500" wire:model="apiKey" hint="No Asaas, em Integrações, Chaves de API." required />
            <button class="button" type="submit" wire:loading.attr="disabled">{{ is_null($connectedOn) ? 'Ligar conta' : 'Trocar chave' }}</button>
        </form>
    </div>

    <aside class="stack side">
        <p class="lease-status">{{ is_null($connectedOn) ? 'Nenhuma conta ligada' : 'Conta ligada' }}</p>
        @if (! is_null($connectedOn))
            <p>Chave guardada em {{ $connectedOn }}.</p>
        @endif
        <p class="soft">Administrador não vê esta tela com a sua conta, nem com a permissão de financeiro.</p>
    </aside>
</div>
