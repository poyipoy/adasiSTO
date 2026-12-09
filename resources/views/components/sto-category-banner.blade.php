@props([
    'isFinishedGood' => false,
    'context' => null,
])

@php
    $categoryLabel = $isFinishedGood ? 'Finished Good' : 'Raw Material';
@endphp

<div {{ $attributes->class(['sto-category-banner', $isFinishedGood ? 'sto-category-banner--fg' : 'sto-category-banner--rm']) }}>
    {{-- Icons reused from the operator sidebar: package ("Scan Finished Good") and full QR ("Scanner"). --}}
    <svg class="sto-category-banner__icon" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        @if($isFinishedGood)
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
        @else
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
        @endif
    </svg>
    <h2 class="sto-category-banner__heading">
        <span class="sto-category-banner__title">{{ $categoryLabel }}</span>
        @if($context)
            <span class="sto-category-banner__context">{{ $context }}</span>
        @endif
    </h2>
</div>
