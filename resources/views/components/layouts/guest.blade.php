@props(['title'])
<x-layouts.base :title="$title">
    <main class="shell">
        <h1>{{ $title }}</h1>
        {{ $slot }}
    </main>
</x-layouts.base>
