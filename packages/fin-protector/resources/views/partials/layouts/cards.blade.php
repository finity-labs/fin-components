{{--
    The cards: each group a grid of cards, as many a line as fit at 19rem each. A resource is a card: its
    checkbox, its name, its badges and its notes in its head, its boxes two a line under it in their order, and
    the lines under the row last. A page or a widget with one box, and a custom permission, is a small card with
    its box in front of its name, after the group's other cards. The tree's partial includes it when the cards
    are set, with $isReadOnly and $compact. Only the templates of a row are here: the ones every layout shares
    are in the tree's partial.

    A card has the look of Filament's section, written out in its classes: Filament's section component starts
    Alpine state of its own on its root, which a card cloned out of Alpine's reach would carry unstarted, and
    takes its heading as text when it is drawn, where the script writes a card's name in later.

    Each spacing is written out whole twice: Filament's own where $compact is false, and the tighter one where
    it is true. Nothing but the spacing differs between the two.
--}}
@php
    use Filament\Infolists\View\Components\IconEntryComponent\IconComponent;
    use Filament\Infolists\View\InfolistsIconAlias;
    use Filament\Support\Icons\Heroicon;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;

    use function Filament\Support\generate_icon_html;
@endphp

{{-- A group's rows: the grid of its cards. --}}
<template x-ref="rows">
    <div class="grid grid-cols-[repeat(auto-fill,minmax(19rem,1fr))] items-start {{ $compact ? 'px-3 py-3' : 'p-6' }} {{ $compact ? 'gap-4' : 'gap-6' }}" x-ignore></div>
</template>

{{-- A resource's card: its head with the row's checkbox, its name, its badges and its notes, then its boxes two a line, then the lines under the row, with the reason of a box nobody can tick among them. --}}
<template x-ref="row">
    <div role="group" class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" data-fin-protector-row>
        <div class="flex items-start gap-x-2 border-b border-gray-200 dark:border-white/10 {{ $compact ? 'px-4 py-3' : 'px-6 py-4' }}">
            {{-- The row's own checkbox goes here. A row with one box to tick keeps the empty place, so the names stand in one column. --}}
            @unless ($isReadOnly)
                <span class="flex h-5 w-4 shrink-0 items-center" data-check></span>
            @endunless
            <div class="grid min-w-0 gap-y-1">
                <div class="flex flex-wrap items-start gap-x-2 gap-y-1 text-sm font-medium text-gray-950 dark:text-white" data-label><span></span></div>
                <div class="grid gap-y-1" data-notes></div>
            </div>
        </div>
        <div class="grid grid-cols-[repeat(2,minmax(0,max-content))] [&>[data-widget]]:col-span-full [&>[data-widget]]:justify-items-start {{ $compact ? 'gap-x-6 gap-y-1.5' : 'gap-4' }} {{ $compact ? 'px-4 py-3' : 'p-6' }}" data-boxes></div>
        <div class="grid gap-y-1 {{ $compact ? 'px-4 pb-3' : 'px-6 pb-6' }}" data-under></div>
    </div>
</template>

{{-- A page or a widget with one box: a small card, the box in front of its name and its badges, its label read aloud only. --}}
<template x-ref="single">
    <div role="group" class="grid gap-y-1 rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 {{ $compact ? 'px-4 py-3' : 'px-6 py-4' }}" data-fin-protector-row>
        <div class="flex items-start gap-x-2">
            <span class="flex h-5 w-4 shrink-0 items-center" data-boxes>
                @if ($isReadOnly)
                    <span class="flex">
                        <span class="fi-in-icon w-auto" data-held hidden>
                            {{ generate_icon_html(Heroicon::OutlinedCheckCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_TRUE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'success')) }}
                            <span class="fi-sr-only">{{ __('filament-infolists::components.entries.icon.true') }}</span>
                        </span>
                        <span class="fi-in-icon w-auto" data-not-held hidden>
                            {{ generate_icon_html(Heroicon::OutlinedXCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_FALSE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'gray')) }}
                            <span class="fi-sr-only">{{ __('filament-infolists::components.entries.icon.false') }}</span>
                        </span>
                        <span class="fi-sr-only" data-text></span>
                    </span>
                @else
                    <label class="flex">
                        <x-filament::input.checkbox />
                        <span class="fi-sr-only" data-text></span>
                    </label>
                @endif
            </span>
            <div class="flex flex-wrap items-start gap-x-2 gap-y-1 text-sm font-medium text-gray-950 dark:text-white" data-label><span></span></div>
        </div>
        <div class="grid gap-y-1 ps-6" data-notes></div>
    </div>
</template>

{{-- A custom permission: a small card with its box, whose label is its name. --}}
<template x-ref="custom">
    <div class="flex flex-wrap gap-x-4 gap-y-1 rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 {{ $compact ? 'px-4 py-3' : 'px-6 py-4' }}" data-fin-protector-row></div>
</template>

{{-- A box with its label, on a card. --}}
<template x-ref="box">
    <div class="grid">
        @if ($isReadOnly)
            {{-- Filament's icons of a yes-or-no entry, in its icon entry's own class, each with the word it reads aloud. The cross is gray: a role that holds a few of 300 permissions would be a page of red. --}}
            <span class="flex items-center gap-x-2 text-sm text-gray-700 dark:text-gray-200">
                <span class="fi-in-icon w-auto" data-held hidden>
                    {{ generate_icon_html(Heroicon::OutlinedCheckCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_TRUE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'success')) }}
                    <span class="fi-sr-only">{{ __('filament-infolists::components.entries.icon.true') }}</span>
                </span>
                <span class="fi-in-icon w-auto" data-not-held hidden>
                    {{ generate_icon_html(Heroicon::OutlinedXCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_FALSE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'gray')) }}
                    <span class="fi-sr-only">{{ __('filament-infolists::components.entries.icon.false') }}</span>
                </span>
                <span data-text></span>
            </span>
        @else
            <label class="flex items-center gap-x-2 text-sm text-gray-700 dark:text-gray-200">
                <x-filament::input.checkbox />
                <span data-text></span>
            </label>
        @endif
    </div>
</template>
