@props(['title', 'description' => '', 'count' => null, 'headerClass' => '',
        // Dark text on the band, for a band too light for white to read on.
        'headerDark' => false,
        // Colours the whole card rather than just its header band.
        'surfaceClass' => 'bg-white border-base-300'])

{{-- A card with a headerClass has a coloured band across its top, edge to
     edge, so the text on it goes light — or dark, where the band is. --}}
@php
    $tinted = filled($headerClass);
    $titleTone = ! $tinted ? 'text-base-content/80' : ($headerDark ? 'text-[#212121]' : 'text-white');
    $subTone = ! $tinted ? 'text-base-content/60' : ($headerDark ? 'text-[#212121]/75' : 'text-white/80');
@endphp

<div class="w-full mb-4 px-4 py-2 border rounded-lg {{ $surfaceClass }}">
    <div class="flex flex-col items-start border-b border-base-300 py-1 {{ $tinted ? '-mx-4 -mt-2 mb-0 rounded-t-lg px-4 pt-3 pb-2 ' . $headerClass : '' }}">
        <div class="flex w-full items-center justify-between">
            <h2 class="font-alkalami text-base font-semibold mb-0 {{ $titleTone }}">{{ $title }}</h2>
            @isset($count)
                <span class="text-xs {{ $subTone }}">{{ $count }} record{{ $count == 1 ? '' : 's' }}</span>
            @endisset
            {{-- Something to act on the card with, in the count's place. --}}
            @isset($action)
                <div>{{ $action }}</div>
            @endisset
        </div>
        @if ($description)
            <p class="font-sans text-sm font-normal m-0 {{ $subTone }}">{{ $description }}</p>
        @endif
    </div>
    <div class="py-4">
        {{ $slot }}
    </div>
</div>
