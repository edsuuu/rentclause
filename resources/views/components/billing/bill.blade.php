@props(['bill'])
<dl class="bill">
    @foreach ($bill['lines'] as $line)
        <div><dt>{{ $line['description'] }}</dt><dd>{{ $line['amount'] }}</dd></div>
    @endforeach
    <div class="bill-total"><dt>{{ $bill['totalLabel'] }}</dt><dd data-testid="bill-total">{{ $bill['total'] }}</dd></div>
</dl>
