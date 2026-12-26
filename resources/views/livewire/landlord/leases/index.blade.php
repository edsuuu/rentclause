<div class="stack">
    <x-ui.error name="invitation" />
    <p role="status" @class(['notice notice-good' => $notice !== ''])>{{ $notice }}</p>

    @if (! empty($invitations))
        <section>
            <h2>Convites</h2>
            <p class="soft">O link vai só para o e-mail do convidado. O rascunho do contrato nasce quando a pessoa aceita.</p>
            <ul class="invites">
                @foreach ($invitations as $invitation)
                    <li class="invite" wire:key="invitation-{{ $invitation['id'] }}" data-testid="invitation">
                        <x-icon.mail />
                        <div class="invite-text">
                            <h3>{{ $invitation['email'] }}</h3>
                            <p>{{ $invitation['property'] }}, aluguel de {{ $invitation['rent'] }}</p>
                            <p>
                                <strong @class(['error' => ! $invitation['isPending']])>{{ $invitation['status'] }}</strong>
                                @if ($invitation['isPending'])
                                    <span class="soft">Vale até {{ $invitation['expiresOn'] }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="actions" wire:cloak>
                            <button class="button button-plain" type="button" wire:click="resend({{ $invitation['id'] }})" wire:loading.attr="disabled"><x-icon.send /> Reenviar</button>
                            <a class="button button-plain" href="{{ route('landlord.leases.invitation', $invitation['id']) }}"><x-icon.pencil /> Mudar</a>
                            <button class="button button-plain" type="button" wire:click="cancel({{ $invitation['id'] }})" wire:confirm="Cancelar o convite? O link deixa de valer." wire:loading.attr="disabled">Cancelar</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (empty($rows))
        <x-ui.empty title="Nenhum contrato ainda">
            <p>Escolha o imóvel, escreva o e-mail de quem vai alugar e preencha os valores. Nada é enviado para assinatura sem você conferir.</p>
        </x-ui.empty>
    @else
        <section>
            @if (! empty($invitations))
                <h2>Contratos</h2>
            @endif
            <table class="ledger" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Imóvel</th>
                        <th scope="col" role="columnheader">Locatário</th>
                        <th scope="col" role="columnheader">Prazo</th>
                        <th scope="col" role="columnheader" class="number">Aluguel</th>
                        <th scope="col" role="columnheader">Situação</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($rows as $row)
                        <tr role="row" wire:key="lease-{{ $row['id'] }}">
                            <td role="cell" data-label="Imóvel"><a href="{{ route('landlord.leases.show', $row['id']) }}">{{ $row['property'] }}</a></td>
                            <td role="cell" data-label="Locatário">{{ $row['tenant'] }}</td>
                            <td role="cell" data-label="Prazo">{{ $row['period'] }}</td>
                            <td role="cell" data-label="Aluguel" class="number">{{ $row['rent'] }}</td>
                            <td role="cell" data-label="Situação">{{ $row['status'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $leases->links('components.ui.pagination') }}
        </section>
    @endif
</div>
