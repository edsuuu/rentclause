<div class="grid gap-6">
    <x-ui.error name="lease" />

    <p data-testid="lease-status">Situação: <strong>{{ $status }}</strong></p>

    <article class="paper">
        @include('contracts.document')
        @if (! is_null($version->content_sha256))
            <p>SHA-256 do conteúdo travado: <span class="hash" data-testid="content-hash">{{ $version->content_sha256 }}</span></p>
        @endif
    </article>

    @if ($canSend)
        <section class="paper" wire:cloak>
            <h2>Enviar para assinatura</h2>
            <p>Depois de enviado, o texto trava e ninguém consegue mudar.</p>
            <div class="flex flex-wrap gap-3">
                <button class="button" type="button" wire:click="send" wire:loading.attr="disabled">Enviar para assinatura</button>
                <a class="button button-plain" href="{{ route('landlord.leases.edit', $leaseId) }}">Editar rascunho</a>
            </div>
        </section>
    @endif

    @if ($canSign)
        <section class="paper">
            <h2>Assinar</h2>
            <p>Esta é uma assinatura eletrônica simples. Ela registra a sua conta, o e-mail confirmado, a data, a hora, o endereço IP e o aparelho. Ela não confere documento de identidade e não usa certificado ICP-Brasil.</p>
            @if ($isEmailVerified)
                <form class="form" wire:submit="sign" wire:cloak>
                    <x-ui.error name="signature" />
                    <x-ui.field name="password" label="Repita a sua senha" type="password" wire:model="password" autocomplete="current-password" required />
                    <label class="check">
                        <input type="checkbox" wire:model="accepted">
                        <span>Li o contrato e aceito assinar eletronicamente.</span>
                    </label>
                    <x-ui.error name="accepted" />
                    <button class="button" type="submit" wire:loading.attr="disabled">Assinar contrato</button>
                </form>
            @else
                <p class="error">Confirme o seu e-mail antes de assinar.</p>
                <a class="button" href="{{ route('verification.notice') }}">Confirmar e-mail</a>
            @endif
        </section>
    @endif

    @if ($isWaitingForOthers)
        <p role="status">Você já assinou. Falta a outra parte.</p>
    @endif

    @if ($needsActivation)
        <section class="paper" wire:cloak>
            <p>Todos assinaram, mas o PDF ainda não foi gerado.</p>
            <button class="button" type="button" wire:click="activate" wire:loading.attr="disabled">Concluir contrato</button>
        </section>
    @endif

    @if (! is_null($version->document_id))
        <p><a class="button" href="{{ route('documents.show', $version->document_id) }}">Abrir PDF assinado</a></p>
    @endif

    @if (! empty($signatures))
        <section class="paper">
            <h2>Quem assinou</h2>
            <ul class="grid gap-2">
                @foreach ($signatures as $signature)
                    <li data-testid="signature">{{ $signature['role'] }}: {{ $signature['name'] }}, em {{ $signature['signed_at'] }} (Brasília).</li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
