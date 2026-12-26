<x-layouts.guest :title="$role === App\Domain\SignatoryRole::Tenant ? 'Convite para alugar' : 'Convite para fiança'">
    @if ($role === App\Domain\SignatoryRole::Tenant)
        <p><strong>{{ $landlord }}</strong> quer alugar este imóvel para você:</p>
    @elseif ($role === App\Domain\SignatoryRole::Guarantor)
        <p><strong>{{ $landlord }}</strong> quer que você seja fiador do contrato deste imóvel:</p>
    @else
        <p><strong>{{ $landlord }}</strong> pede que você autorize a fiança do seu cônjuge no contrato deste imóvel:</p>
    @endif
    <p class="address">{{ $address }}</p>
    <p>Aceitar não assina nada. O contrato chega depois, para você ler antes.</p>
    <x-ui.error name="invitation" />
    @auth
        <form method="POST" action="{{ route('invitations.accept', $token) }}">
            @csrf
            <button class="button button-big" type="submit">Aceitar convite</button>
        </form>
        <p class="hint">Aceitar confirma que {{ $email }} é seu e mostra ao locador o seu nome e o seu CPF, que vão no contrato.</p>
    @else
        <p>O convite vale para a conta de <strong>{{ $email }}</strong>. Entre com ela, ou crie uma, e volte para cá.</p>
        <div class="actions">
            <a class="button" href="{{ route('register') }}">Criar conta</a>
            <a class="button button-plain" href="{{ route('login') }}">Já tenho conta</a>
        </div>
    @endauth
</x-layouts.guest>
