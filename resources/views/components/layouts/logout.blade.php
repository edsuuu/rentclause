<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button class="nav-link" type="submit">
        <x-icon.log-out />
        <span>Sair</span>
    </button>
</form>
