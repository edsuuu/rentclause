<x-layouts.guest title="Este convite é de outra conta">
    <p>Ele foi enviado para {{ $invited }}, e você entrou como {{ $current }}.</p>
    <p>Saia e abra o link do e-mail de novo com a conta certa.</p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="button button-big" type="submit">Sair desta conta</button>
    </form>
</x-layouts.guest>
