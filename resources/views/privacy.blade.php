@use('App\Services\Privacy\RecordConsent')
<x-layouts.guest title="Aviso de privacidade">
    <p class="soft">Versão de {{ RecordConsent::label(RecordConsent::currentVersion()) }}</p>
    <h2>O que guardamos</h2>
    <p>Nome, CPF e e-mail, que vão no contrato e no recibo. O endereço do imóvel, os valores, os pagamentos e as fotos e mensagens que você envia. Na assinatura, também a data, o endereço IP e o aparelho.</p>
    <h2>Quem vê</h2>
    <p>As partes do contrato e o administrador que o locador escolher, só no que ele permitir. Cada documento e foto aberto fica registrado com quem abriu e quando.</p>
    <h2>Pagamento</h2>
    <p>Para emitir o Pix e o boleto, o nome, o CPF e o e-mail do locatário vão para o Asaas, na conta do próprio locador. O dinheiro não passa por aqui.</p>
    <h2>Por quanto tempo</h2>
    <p>Você apaga a conta quando não tiver contrato ativo. O contrato assinado e os recibos ficam por pelo menos {{ config('rentclause.privacy.retention_years') }} anos, porque são prova das duas partes.</p>
    <h2>O que você pode fazer</h2>
    <p>Em Conta, você baixa os seus dados e apaga a conta. Para corrigir um dado, fale com quem mantém este sistema.</p>
    @auth
        <a href="{{ url('/') }}">Voltar</a>
    @else
        <a href="{{ route('register') }}">Voltar para criar a conta</a>
    @endauth
</x-layouts.guest>
