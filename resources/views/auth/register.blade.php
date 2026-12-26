<x-layouts.guest title="Criar conta">
    <p>A mesma conta serve para o locador e para o locatário.</p>
    <form class="stack-tight" method="POST" action="{{ route('register.store') }}">
        @csrf
        <x-ui.field name="name" label="Nome completo" :value="old('name')" autocomplete="name" maxlength="120" required />
        <x-ui.field name="cpf" label="CPF" :value="old('cpf')" inputmode="numeric" autocomplete="off" hint="Vai no contrato e no recibo." required />
        <x-ui.field name="email" label="E-mail" type="email" :value="old('email', session('invited_email'))" autocomplete="username" required />
        <x-ui.field name="password" label="Senha" type="password" autocomplete="new-password" hint="Pelo menos 10 caracteres." minlength="10" required />
        <x-ui.field name="password_confirmation" label="Repita a senha" type="password" autocomplete="new-password" required />
        <button class="button button-big" type="submit">Criar conta</button>
    </form>
    <a href="{{ route('login') }}">Já tenho conta</a>
</x-layouts.guest>
