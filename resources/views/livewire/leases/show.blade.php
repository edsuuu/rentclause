<div @class(['split', 'split-lease', 'split-signed' => ! is_null($version->document_id)])>
    <article @class(['sheet', 'sheet-lease', 'sheet-body', 'sheet-locked' => ! is_null($version->content_sha256)])>
        @include($template)
        @if (! is_null($version->content_sha256))
            <p class="sealed"><x-icon.lock /> <span>SHA-256 do conteúdo travado: <span class="hash" data-testid="content-hash">{{ $version->content_sha256 }}</span></span></p>
        @endif
    </article>

    <aside class="stack side">
        <x-ui.error name="lease" />
        <p class="lease-status" data-testid="lease-status">Situação: <strong>{{ $isAddendum ? $version->status->label() : $lease->statusLabel() }}</strong></p>

        @if (! empty($closing))
            <div class="notice" data-testid="closing">
                <p><strong>{{ $closing['title'] }}</strong> por {{ $closing['by'] }}, em {{ $closing['on'] }}.</p>
                <p>Motivo: {{ $closing['reason'] }}</p>
            </div>
        @endif

        @foreach ($otherVersions as $other)
            @if ($other['needsMe'])
                <section class="call" wire:key="call-{{ $loop->index }}">
                    <p>{{ $other['title'] }} espera a sua assinatura.</p>
                    <a class="button" href="{{ $other['url'] }}"><x-icon.file-text /> Ler e assinar</a>
                </section>
            @endif
        @endforeach

        @if (! empty($facts))
            <section class="stack-tight">
                <h2>Como está hoje</h2>
                <dl class="facts" data-testid="facts">
                    @foreach ($facts as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if (! is_null($exitRequest))
            <section class="notice" data-testid="exit-request">
                <h2>Saída avisada para {{ $exitRequest['leavesOn'] }}</h2>
                <p>Aviso feito em {{ $exitRequest['requestedOn'] }}. Multa e falta de aviso, pela conta desse dia: {{ $exitRequest['cost'] }}.</p>
                <p>O contrato vale até a entrega das chaves.</p>
            </section>
        @endif

        @if ($isWaitingForOthers)
            <p class="notice" role="status">Você já assinou. O contrato espera as outras assinaturas.</p>
        @endif

        @if (! is_null($version->document_id))
            <a class="button" href="{{ route('documents.show', $version->document_id) }}"><x-icon.file-text /> Abrir PDF assinado</a>
        @endif

        @if ($needsGuarantor)
            <livewire:landlord.leases.guarantor :lease="$lease" :key="'guarantor-'.$lease->id" />
        @endif

        @if ($canSend)
            <section class="stack-tight" wire:cloak>
                <h2>Enviar para assinatura</h2>
                <p>Confira o texto ao lado. Depois de enviado, ele trava e ninguém consegue mudar.</p>
                <button class="button" type="button" wire:click="send" wire:loading.attr="disabled"><x-icon.send /> Enviar para assinatura</button>
                @unless ($isAddendum)
                    <a class="button button-plain" href="{{ route('landlord.leases.edit', $lease->id) }}"><x-icon.pencil /> Editar rascunho</a>
                @endunless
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

        @if ($canCancel || $canDecline)
            <details class="fold" @error('reason') open @enderror>
                <summary>{{ $canCancel ? 'Cancelar este envio' : 'Não vou assinar' }}</summary>
                <form class="stack-tight" wire:submit="{{ $canCancel ? 'cancel' : 'decline' }}" wire:cloak>
                    <p>{{ $canCancel ? 'Esta versão deixa de aceitar assinatura, e quem já assinou precisa assinar a próxima.' : 'O locador recebe o motivo e pode corrigir e enviar de novo.' }}</p>
                    <x-ui.field name="reason" label="Motivo" wire:model="reason" maxlength="255" multiline required />
                    <button class="button button-plain" type="submit" wire:loading.attr="disabled">{{ $canCancel ? 'Cancelar envio' : 'Recusar assinatura' }}</button>
                </form>
            </details>
        @endif

        @if ($needsActivation)
            <section class="stack-tight" wire:cloak>
                <p>Todos assinaram, mas o PDF ainda não foi gerado.</p>
                <button class="button" type="button" wire:click="activate" wire:loading.attr="disabled">Concluir contrato</button>
            </section>
        @endif

        @if ($canManage)
            <section class="stack-tight">
                <h2>Mudar ou encerrar</h2>
                <div class="actions">
                    <a class="button button-plain" href="{{ route('landlord.leases.addendum', $lease->id) }}"><x-icon.plus /> Renovar ou fazer aditivo</a>
                    @if ($canAdjust)
                        <a class="button button-plain" href="{{ route('landlord.leases.adjust', $lease->id) }}"><x-icon.calendar-days /> Reajustar aluguel</a>
                    @endif
                    <a class="button button-plain" href="{{ route('landlord.leases.end', $lease->id) }}"><x-icon.door-open /> Registrar entrega das chaves</a>
                </div>
            </section>
        @endif

        @if ($canLeave && is_null($exitRequest))
            <a class="button button-plain" href="{{ route('tenant.exit') }}"><x-icon.door-open /> Avisar que vou sair</a>
        @endif

        @if ($hasSettlement)
            <a class="button" href="{{ route("{$area}.leases.settlement", $lease->id) }}"><x-icon.wallet /> Abrir o acerto final</a>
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

        @if (! empty($otherVersions) || ! empty($adjustments))
            <section class="stack-tight">
                <h2>Outros papéis deste contrato</h2>
                <ul class="tasks">
                    @foreach ($adjustments as $adjustment)
                        <li><a href="{{ $adjustment['url'] }}">{{ $adjustment['label'] }}</a></li>
                    @endforeach
                    @foreach ($otherVersions as $other)
                        <li><a href="{{ $other['url'] }}">{{ $other['title'] }}</a> <span class="soft">{{ $other['status'] }}</span></li>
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
