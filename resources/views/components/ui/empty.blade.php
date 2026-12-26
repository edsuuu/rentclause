@props(['title'])
<div {{ $attributes->class('empty') }}>
    <span class="empty-hook" aria-hidden="true"></span>
    <div class="empty-text">
        <h2>{{ $title }}</h2>
        {{ $slot }}
    </div>
</div>
