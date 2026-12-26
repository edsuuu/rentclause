<div class="split">
    <div class="stack">
        <p role="status" @class(['notice notice-good' => $notice !== ''])>{{ $notice }}</p>

        <section class="stack-tight">
            <h2>Os seus dados</h2>
            <dl class="facts">
                <div><dt>Nome</dt><dd>{{ $name }}</dd></div>
                <div><dt>CPF</dt><dd>{{ $cpf ?? 'Não informado' }}</dd></div>
                <div><dt>E-mail</dt><dd>{{ $email }}</dd></div>
            </dl>
            <p>O arquivo traz a sua conta, contratos, pagamentos, assinaturas, fotos e mensagens que você enviou e os documentos que abriu. Dado de outra pessoa não vai junto.</p>
            <a class="button" href="{{ route('account.export') }}" download><x-icon.file-text /> Baixar os meus dados</a>
        </section>

        <section class="stack-tight">
            <h2>Apagar a conta</h2>
            <p>O seu nome, CPF e e-mail saem da conta, e ninguém mais entra com ela. O contrato assinado e os recibos ficam guardados por pelo menos {{ $retentionYears }} anos, com os dados da assinatura, porque também são prova da outra parte.</p>
            @if (! is_null($refusal))
                <p class="notice" data-testid="delete-refusal">{{ $refusal }}</p>
            @else
                <details class="fold" @if ($errors->any()) open @endif>
                    <summary>Quero apagar a minha conta</summary>
                    <form class="stack-tight" wire:submit="delete" wire:cloak>
                        <p>Baixe os seus dados antes. Depois de apagar, não tem volta.</p>
                        <x-ui.error name="delete" />
                        <x-ui.field name="password" label="Repita a sua senha" type="password" wire:model="password" autocomplete="current-password" required />
                        <label class="check">
                            <input type="checkbox" wire:model="confirmed">
                            <span>Entendi que a conta não volta.</span>
                        </label>
                        <x-ui.error name="confirmed" />
                        <button class="button" type="submit" wire:loading.attr="disabled"><x-icon.trash /> Apagar a conta</button>
                    </form>
                </details>
            @endif
        </section>
    </div>

    <aside class="stack side">
        <section class="stack-tight">
            <h2>Aviso de privacidade</h2>
            @forelse ($consents as $consent)
                <p>Você aceitou a versão de {{ $consent['version'] }} em {{ $consent['at'] }}.</p>
            @empty
                <p>Você ainda não aceitou nenhuma versão.</p>
            @endforelse
            <a href="{{ route('privacy') }}">Ler o aviso</a>
            @if ($needsConsent)
                <p class="notice">A versão que vale hoje é a de {{ $currentVersion }}.</p>
                <button class="button" type="button" wire:click="acceptPrivacy" wire:loading.attr="disabled" wire:cloak>Li e aceito</button>
            @endif
        </section>
        <section class="stack-tight">
            <h2>Senha</h2>
            <p>Para trocar, saia e use Esqueci a senha na tela de entrada.</p>
        </section>
    </aside>
</div>
