<x-mail::message>
# {{ $isOverdue ? 'Aluguel em aberto' : 'Lembrete do aluguel' }}

A cobrança de {{ $competence }} do imóvel {{ $property }} {{ $isOverdue ? 'venceu' : 'vence' }} em {{ $dueOn }}.

Valor em aberto: {{ $principal }}
@if (! is_null($fine))

Multa: {{ $fine }}
@endif
@if (! is_null($interest))

Juros até hoje: {{ $interest }}
@endif

**Total para pagar hoje: {{ $total }}**

<x-mail::button :url="$url">
Ver a cobrança
</x-mail::button>

Se você já pagou, ignore este aviso. A baixa pode levar alguns minutos.
</x-mail::message>
