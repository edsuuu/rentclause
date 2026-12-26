@props(['month'])
<section class="tally" aria-label="Valores de {{ $month['label'] }}">
    <div class="tally-main">
        <p>Vence em {{ $month['label'] }}</p>
        <p class="figure">{{ $month['expected'] }}</p>
    </div>
    <div>
        <p>Já entrou</p>
        <p class="figure figure-paid" data-testid="month-paid">{{ $month['paid'] }}</p>
    </div>
    <div>
        <p>Falta entrar</p>
        <p class="figure">{{ $month['open'] }}</p>
    </div>
    <div>
        <p>Em atraso, de qualquer mês</p>
        <p @class(['figure', 'figure-overdue' => $month['hasOverdue']])>{{ $month['overdue'] }}</p>
    </div>
</section>
