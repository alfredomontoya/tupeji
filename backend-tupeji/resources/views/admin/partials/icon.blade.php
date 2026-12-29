@php
    $paths = [
        'view' => '<path d="M1.8 8s2.6-4.6 6.2-4.6S14.2 8 14.2 8s-2.6 4.6-6.2 4.6S1.8 8 1.8 8Z"/><circle cx="8" cy="8" r="2"/>',
        'edit' => '<path d="M11.4 2.2 13.8 4.6 5.6 12.8 2.8 13.4l.6-2.8 8-8.4Z"/><path d="m10.4 3.2 2.4 2.4"/>',
        'delete' => '<circle cx="8" cy="8" r="5.8"/><path d="m5.9 5.9 4.2 4.2m0-4.2-4.2 4.2"/>',
        'back' => '<path d="M12.8 8H3.2m3.6-3.6L3.2 8l3.6 3.6"/>',
    ];
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    {!! $paths[$name] ?? '' !!}
</svg>
