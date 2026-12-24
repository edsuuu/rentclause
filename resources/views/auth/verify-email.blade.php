<x-layouts.guest title="Confirme o seu e-mail">
    <p>Mandamos um link para o seu e-mail. Só conta com e-mail confirmado assina contrato.</p>
    @if (session('status') === 'verification-link-sent')
        <p role="status">Mandamos outro link.</p>
    @endif
    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="button" type="submit">Mandar outro link</button>
    </form>
    <p><a href="{{ route('home') }}">Voltar</a></p>
</x-layouts.guest>
