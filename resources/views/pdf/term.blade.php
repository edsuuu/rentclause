@extends('pdf.layout')
@section('title', $title)
@section('content')
    @include($view)
    @isset ($contentSha256)
        <p>SHA-256 do conteúdo: <span class="hash">{{ $contentSha256 }}</span></p>
    @endisset
@endsection
