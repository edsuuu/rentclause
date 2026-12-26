<div class="split split-lease">
    <article @class(['sheet', 'sheet-lease', 'sheet-body', 'sheet-locked' => ! is_null($version->content_sha256)])>
        @include('contracts.document')
        @if (! is_null($version->content_sha256))
            <p class="sealed"><x-icon.lock /> <span>SHA-256 do conteúdo travado: <span class="hash" data-testid="content-hash">{{ $version->content_sha256 }}</span></span></p>
        @endif
    </article>

    <aside class="stack side">
        <x-ui.error name="lease" />
        <p class="lease-status" data-testid="lease-status">Situação: <strong>{{ $status }}</strong></p>

        @if ($isWaitingForOthers)
            <p class="notice" role="status">Você já assinou. Falta a outra parte.</p>
        @endif

        @if (! is_null($version->document_id))
            <a class="button" href="{{ route('documents.show', $version->document_id) }}"><x-icon.file-text /> Abrir PDF assinado</a>
        @endif

        @if ($canSend)
            <section class="stack-tight" wire:cloak>
                <h2>Enviar para assinatura</h2>
                <p>Confira o texto ao lado. Depois de enviado, ele trava e ninguém consegue mudar.</p>
                <button class="button" type="button" wire:click="send" wire:loading.attr="disabled"><x-icon.send /> Enviar para assinatura</button>
                <a class="button button-plain" href="{{ route('landlord.leases.edit', $leaseId) }}"><x-icon.pencil /> Editar rascunho</a>
            </section>
        @endif

        @if ($canSign)
            <section class="stack-tight">
                <h2>Assinar</h2>
                @if ($isEmailVerified)
                    <form class="stack-tight" wire:submit="sign" wire:cloak>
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
                <p class="hint">Esta é uma assinatura eletrônica simples. Ela registra a sua conta, o e-mail confirmado, a data, a hora, o endereço IP e o aparelho. Ela não confere documento de identidade e não usa certificado ICP-Brasil.</p>
            </section>
        @endif

        @if ($needsActivation)
            <section class="stack-tight" wire:cloak>
                <p>Todos assinaram, mas o PDF ainda não foi gerado.</p>
                <button class="button" type="button" wire:click="activate" wire:loading.attr="disabled">Concluir contrato</button>
            </section>
        @endif

        @if (! empty($signatures))
            <section class="stack-tight">
                <h2>Quem assinou</h2>
                <ul class="signatures">
                    @foreach ($signatures as $signature)
                        <li data-testid="signature">
                            <span class="signature-name">{{ $signature['name'] }}</span>
                            <span class="soft">{{ $signature['role'] }}, em {{ $signature['signed_at'] }} (Brasília)</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if (! empty($years))
            <section class="stack-tight">
                <h2>Mês a mês</h2>
                <x-ui.timeline :years="$years" />
            </section>
        @endif
    </aside>
</div>
