<section class="due" @if ($isOpen && is_null($payment['pixCode'])) wire:init="openPayment" @endif>
    <div @class(['fob', 'fob-overdue' => $isOverdue])>
        <h2>{{ $property }}</h2>
        <p class="amount" data-testid="total">{{ $bill['total'] }}</p>
        @if ($isPaid)
            <p class="stamp stamp-big">Pago</p>
        @elseif ($isOpen)
            <p class="fob-due">{{ $isOverdue ? 'Venceu' : 'Vence' }} em <strong data-testid="due-on">{{ $dueOn }}</strong></p>
        @else
            <p class="fob-due">{{ $status }}</p>
        @endif
        <p>Aluguel de {{ $competence }}</p>
    </div>

    <div class="due-pay">
        @if ($isOpen)
            <x-billing.pay :payment="$payment" />
        @elseif (! $isPaid)
            <p class="notice">O locador cancelou esta cobrança. Não pague por um código antigo dela.</p>
        @endif

        <section>
            <h3>O que está nesta cobrança</h3>
            <x-billing.bill :bill="$bill" />
        </section>

        @if (! empty($payments))
            <section>
                <h3>O que você já pagou</h3>
                <ul class="tasks">
                    @foreach ($payments as $paid)
                        <li wire:key="payment-{{ $paid['id'] }}">
                            <span>{{ $paid['amount'] }} em {{ $paid['paidOn'] }}{{ is_null($paid['refunded']) ? '' : ', com '.$paid['refunded'].' devolvidos' }}</span>
                            @if (! is_null($paid['receipt']))
                                <a href="{{ route('receipts.pdf', $paid['receipt']['id']) }}">Recibo {{ $paid['receipt']['number'] }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</section>
