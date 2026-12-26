@extends('pdf.layout')
@section('title', $version->kind->label().' do contrato '.$version->lease_id)
@section('content')
    @include($view)

    <h2>Registro das assinaturas</h2>
    <p>Assinatura eletrônica simples: registra a conta, o e-mail confirmado e o aparelho de quem assinou. Não confere documento de identidade e não usa certificado ICP-Brasil.</p>
    <p>SHA-256 do conteúdo assinado (versão {{ $version->number }}):<br><span class="hash">{{ $version->content_sha256 }}</span></p>
    @foreach ($signatures as $signature)
        <div class="trail">
            <strong>{{ $signature['role'] }}: {{ $signature['name'] }}</strong>, CPF {{ $signature['cpf'] }}<br>
            E-mail {{ $signature['email'] }}, confirmado em {{ $signature['email_verified_at'] }} (Brasília)<br>
            Assinou em {{ $signature['signed_at'] }} (Brasília), {{ $signature['signed_at_utc'] }} (UTC)<br>
            IP {{ $signature['ip'] }}, aparelho: {{ $signature['user_agent'] }}<br>
            Hash assinado: <span class="hash">{{ $signature['content_sha256'] }}</span>
        </div>
    @endforeach
@endsection
