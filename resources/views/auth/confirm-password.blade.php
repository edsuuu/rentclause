<x-layouts.guest title="Confirme a sua senha">
    <p>Por segurança, repita a senha para continuar.</p>
    <form class="form" method="POST" action="{{ route('password.confirm.store') }}">
        @csrf
        <x-ui.field name="password" label="Senha" type="password" autocomplete="current-password" required />
        <button class="button" type="submit">Continuar</button>
    </form>
</x-layouts.guest>
