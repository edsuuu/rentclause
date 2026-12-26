<x-mail::message>
# {{ $subject }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$url">
{{ $button }}
</x-mail::button>
</x-mail::message>
