@extends('pdf.layout')
@section('title', 'Recibo '.$number)
@section('content')
    <h1>Recibo de aluguel nº {{ $number }}</h1>
    @if ($isSimulated)
        <p class="simulated"><strong>PAGAMENTO SIMULADO.</strong> Nenhum dinheiro foi movimentado. Este recibo não prova pagamento.</p>
    @endif
    @if (! empty($refunds))
        <p class="notice">
            <strong>{{ $isFullyRefunded ? 'RECIBO ESTORNADO.' : 'RECIBO ESTORNADO EM PARTE.' }}</strong>
            @foreach ($refunds as $refund)
                Devolvido {{ $refund['amount'] }} em {{ $refund['refundedOn'] }}.
            @endforeach
        </p>
    @endif
    <p>
        <strong>Locador:</strong> {{ $landlord['name'] }}, CPF {{ $landlord['cpf'] }}<br>
        <strong>Locatário:</strong> {{ $tenant['name'] }}, CPF {{ $tenant['cpf'] }}<br>
        <strong>Imóvel:</strong> {{ $address }}
    </p>
    <p>Referente a {{ $competence }}, com vencimento em {{ $dueOn }}.</p>
    <table>
        <thead>
            <tr><th>Item</th><th class="right">Valor</th></tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr><td>{{ $item['description'] }}</td><td class="right">{{ $item['amount'] }}</td></tr>
            @endforeach
            @if (! empty($parts))
                <tr><td>Total do mês</td><td class="right">{{ $chargeTotal }}</td></tr>
                @foreach ($parts as $part)
                    <tr><td>{{ $part['description'] }}</td><td class="right">{{ $part['amount'] }}</td></tr>
                @endforeach
            @endif
            <tr><td><strong>Total recebido</strong></td><td class="right"><strong>{{ $amount }}</strong></td></tr>
        </tbody>
    </table>
    @if ($isManual)
        <p>Pagamento recebido fora do sistema e registrado pelo locador.</p>
    @endif
    <p>Pago em {{ $paidAt }} (Brasília). Recibo emitido em {{ $issuedAt }}.</p>
@endsection
