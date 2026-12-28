{{--
    The list: one grid per group, so the names stand in one column. A row's name stands in a fixed first
    column, and its boxes beside it on one line, as many as fit, which wraps only where the next box does not
    fit. A box of Filament's twelve abilities stands in its place: the script gives every resource row of a
    group a place for each ability the group's resources have, in Filament's order, each as wide as the widest
    label the group gives that ability, and empty where the row lacks it. So the places of a group are as wide
    in every row, a line wraps at the same place in every row, and a place lines up down the group. An empty
    place has its width and no height, and the space between a row's lines stands above each box, not between
    the lines, so a line of only empty places, which a narrow window can wrap, adds nothing. The script
    leaves out the empty places after a row's last box, and puts the row's other boxes after its places. A page,
    a widget and a custom permission keep their boxes after the name. The tree's partial includes it when the
    list is set, with $isReadOnly and $compact. Only the templates of a row are here: the ones every layout
    shares are in the tree's partial.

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

{{-- A group's rows: one grid, the names' column and one for the boxes. It scrolls sideways inside its group when it is wider than the page. --}}
<template x-ref="rows">
    <div class="grid grid-cols-[11rem_minmax(0,1fr)] items-start overflow-x-auto {{ $compact ? 'px-3 py-3' : 'p-6' }} {{ $compact ? 'gap-x-4 gap-y-4' : 'gap-x-4 gap-y-8' }}" x-ignore></div>
</template>

{{-- A row: a group of its own over the whole grid, on the grid's own columns. Its checkbox and name in the first; beside them the line of its places and its other boxes, and the lines under the row, with the reason of a box nobody can tick among them. --}}
<template x-ref="row">
    <div role="group" class="col-span-full grid grid-cols-subgrid items-start" data-fin-protector-row>
        <div class="flex min-w-0 items-start gap-x-2">
            {{-- The row's own checkbox goes here. A row with one box to tick keeps the empty place, so the names stand in one column. --}}
            @unless ($isReadOnly)
                <span class="flex h-5 w-4 shrink-0 items-center" data-check></span>
            @endunless
            <div class="grid min-w-0 gap-y-1">
                <div class="flex flex-wrap items-start gap-x-2 gap-y-1 text-sm font-medium text-gray-950 dark:text-white" data-label><span></span></div>
                <div class="grid gap-y-1" data-notes></div>
            </div>
        </div>
        <div class="grid min-w-0 {{ $compact ? 'gap-y-1' : 'gap-4' }}">
            {{-- The group's places, which the script puts in, then the row's other boxes: one line, as many as fit, wrapping where the next does not fit. No gap between the lines: each box has the space above it, pulled back here over the first line. --}}
            <div class="flex flex-wrap items-start gap-x-4 [&>[data-widget]]:basis-full [&>[data-widget]]:justify-items-start {{ $compact ? '-mt-1' : '-mt-4' }}" data-places data-boxes></div>
            <div class="grid gap-y-1" data-under></div>
        </div>
    </div>
</template>

{{-- A place of the group's in a row: the row's box of that ability, if it has one, stands in its one cell over an invisible box for each label the group gives the ability, so the place is as wide in every row of the group. --}}
<template x-ref="place">
    <div class="grid" data-place></div>
</template>

{{-- An invisible box: the room of the checkbox, or the view page's icon, and a label, which the script writes in. It gives its place its width and no height. Nothing in it is read, reached or found as a box. --}}
<template x-ref="sizer">
    <span class="invisible col-start-1 row-start-1 flex h-0 items-center gap-x-2 text-sm" aria-hidden="true" data-sizer>
        @if ($isReadOnly)
            <span class="fi-in-icon w-auto">
                {{ generate_icon_html(Heroicon::OutlinedCheckCircle, alias: InfolistsIconAlias::COMPONENTS_ICON_ENTRY_TRUE, attributes: (new FilamentComponentAttributeBag)->color(IconComponent::class, 'success')) }}
            </span>
        @else
            <span class="size-4 shrink-0"></span>
        @endif
        <span></span>
    </span>
</template>

{{-- A custom permission: its box, whose label is its name, over the whole grid. The space above its box is pulled back, so the row keeps its height. --}}
<template x-ref="custom">
    <div class="col-span-full flex flex-wrap gap-x-4 gap-y-1 {{ $compact ? '-mt-1' : '-mt-4' }}" data-fin-protector-row></div>
</template>

{{-- A box with its label, in its place's one cell or after the places, with the space between a row's lines above it. --}}
<template x-ref="box">
    <div class="col-start-1 row-start-1 grid {{ $compact ? 'mt-1' : 'mt-4' }}">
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
