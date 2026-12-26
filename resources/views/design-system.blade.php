<x-layouts.base title="Design system">
    <main class="page" id="conteudo" tabindex="-1">
        <div class="page-head"><h1>Design system</h1></div>

        <section class="stack-tight">
            <h2>Cores</h2>
            <ul class="swatches">
                @foreach (['page', 'paper', 'ink', 'ink-soft', 'rule', 'bottle', 'on-bottle', 'brass', 'brass-ink', 'seal', 'cabinet', 'cabinet-deep'] as $color)
                    <li><span class="swatch swatch-{{ $color }}"></span> <code>--color-{{ $color }}</code></li>
                @endforeach
            </ul>
        </section>

        <section class="stack-tight">
            <h2>Letra</h2>
            <p class="amount">R$ 2.957,50</p>
            <p class="sheet-title">Fraunces nos títulos e nos valores</p>
            <p>Fonte do sistema no texto, com 17 px de base. <span class="hash">000201 em código</span></p>
        </section>

        <section class="stack-tight">
            <h2>Etiquetas do mês</h2>
            <x-ui.timeline :years="[2027 => [
                ['competence' => '2027-01', 'short' => 'jan', 'label' => 'janeiro de 2027', 'state' => 'paid', 'date' => '05/02'],
                ['competence' => '2027-02', 'short' => 'fev', 'label' => 'fevereiro de 2027', 'state' => 'overdue', 'date' => '05/03'],
                ['competence' => '2027-03', 'short' => 'mar', 'label' => 'março de 2027', 'state' => 'open', 'date' => '05/04'],
                ['competence' => '2027-04', 'short' => 'abr', 'label' => 'abril de 2027', 'state' => 'canceled', 'date' => null],
                ['competence' => '2027-05', 'short' => 'mai', 'label' => 'maio de 2027', 'state' => 'future', 'date' => null],
            ]]" />
        </section>

        <section class="stack-tight">
            <h2>Botões e avisos</h2>
            <div class="actions">
                <button class="button" type="button">Principal</button>
                <button class="button button-plain" type="button">Secundário</button>
                <button class="button" type="button" disabled>Desligado</button>
                <a href="#conteudo">Link</a>
                <span class="stamp">Pago</span>
            </div>
            <p class="notice">Aviso</p>
            <p class="notice notice-good">Deu certo</p>
            <p class="notice notice-bad">Deu errado</p>
            <div class="simulated"><p>Pagamento simulado: nada é cobrado de verdade.</p></div>
        </section>

        <section class="stack-tight">
            <h2>Campos</h2>
            <div class="fields">
                <x-ui.field name="sample" label="Campo" hint="Dica do campo" />
                <x-ui.field name="choice" label="Escolha"><option>Uma opção</option></x-ui.field>
            </div>
        </section>

        <x-ui.empty title="Vazio"><p>Um gancho sem chave, com o próximo passo.</p></x-ui.empty>
    </main>
</x-layouts.base>
