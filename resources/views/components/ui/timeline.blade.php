@props(['years'])
<div {{ $attributes->class('rack') }} data-timeline>
    @foreach ($years as $year => $months)
        <section class="rack-year" wire:key="year-{{ $year }}" aria-label="Meses de {{ $year }}">
            <h3>{{ $year }}</h3>
            <ol class="rack-row">
                @foreach ($months as $month)
                    <li class="hook" wire:key="month-{{ $month['competence'] }}">
                        <span class="tag" data-state="{{ $month['state'] }}" data-testid="month-{{ $month['competence'] }}">
                            <span class="tag-month"><span aria-hidden="true">{{ $month['short'] }}</span><span class="sr-only">{{ $month['label'] }}:</span></span>
                            @switch ($month['state'])
                                @case ('paid')
                                    <span class="stamp">Pago</span>
                                    <span class="tag-text">{{ $month['date'] }}</span>
                                    @break
                                @case ('overdue')
                                    <span class="tag-text">venceu<br>{{ $month['date'] }}</span>
                                    @break
                                @case ('open')
                                    <span class="tag-text">vence<br>{{ $month['date'] }}</span>
                                    @break
                                @case ('canceled')
                                    <span class="tag-text">cancelada</span>
                                    @break
                                @default
                                    <span class="sr-only">ainda sem cobrança</span>
                            @endswitch
                        </span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
</div>
