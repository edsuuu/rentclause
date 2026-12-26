<x-layouts.guest title="Escolher senha nova">
    <p>As sessões abertas em outros aparelhos vão ser encerradas.</p>
    <form class="stack-tight" method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.field name="email" label="E-mail" type="email" :value="old('email', $email)" autocomplete="username" required />
        <x-ui.field name="password" label="Senha nova" type="password" autocomplete="new-password" hint="Pelo menos 10 caracteres." minlength="10" required />
        <x-ui.field name="password_confirmation" label="Repita a senha nova" type="password" autocomplete="new-password" required />
        <button class="button button-big" type="submit">Trocar a senha</button>
    </form>
</x-layouts.guest>
