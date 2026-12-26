<x-layouts.guest title="Recuperar a senha">
    <p>Escreva o e-mail da sua conta. O link para escolher outra senha vale por uma hora.</p>
    @if (session('status'))
        <p class="notice notice-good" role="status">{{ session('status') }}</p>
    @endif
    <form class="stack-tight" method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-ui.field name="email" label="E-mail" type="email" :value="old('email')" autocomplete="username" required />
        <button class="button button-big" type="submit">Mandar o link</button>
    </form>
    <a href="{{ route('login') }}">Voltar para a entrada</a>
</x-layouts.guest>
