@foreach ($parties as $party)
    <p>
        <strong>{{ App\Domain\SignatoryRole::from($party['role'])->label() }}:</strong>
        {{ $party['name'] }}, CPF {{ $party['cpf'] }}, e-mail {{ $party['email'] }}.
    </p>
@endforeach
