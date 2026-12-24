<x-layouts.guest title="Entrar">
    <form class="form" method="POST" action="{{ route('login.store') }}">
        @csrf
        <x-ui.field name="email" label="E-mail" type="email" :value="old('email')" autocomplete="username" required />
        <x-ui.field name="password" label="Senha" type="password" autocomplete="current-password" required />
        <label class="check">
            <input type="checkbox" name="remember" value="1">
            <span>Continuar conectado</span>
        </label>
        <button class="button" type="submit">Entrar</button>
    </form>
    <p>Ainda não tem conta? <a href="{{ route('register') }}">Criar conta</a></p>
</x-layouts.guest>
