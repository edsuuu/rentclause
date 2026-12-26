<x-layouts.guest title="Confirme o seu e-mail">
    <p>Mandamos um link para o seu e-mail. Só conta com e-mail confirmado assina contrato.</p>
    @if (session('status') === 'verification-link-sent')
        <p class="notice notice-good" role="status">Mandamos outro link.</p>
    @endif
    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button class="button button-big" type="submit">Mandar outro link</button>
    </form>
    <a href="{{ route('home') }}">Voltar</a>
</x-layouts.guest>
