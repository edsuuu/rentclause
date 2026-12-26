<x-layouts.guest title="Entrar">
    @if (session('status'))
        <p class="notice notice-good" role="status">{{ session('status') }}</p>
    @endif
    <form class="stack-tight" method="POST" action="{{ route('login.store') }}">
        @csrf
        <x-ui.field name="email" label="E-mail" type="email" :value="old('email', session('invited_email'))" autocomplete="username" required />
        <x-ui.field name="password" label="Senha" type="password" autocomplete="current-password" required />
        <label class="check">
            <input type="checkbox" name="remember" value="1">
            <span>Continuar conectado</span>
        </label>
        <button class="button button-big" type="submit">Entrar</button>
    </form>
    <div class="actions">
        <a href="{{ route('register') }}">Criar conta</a>
        <a href="{{ route('password.request') }}">Esqueci a senha</a>
    </div>
</x-layouts.guest>
