{{--
    The matrix: each group a table, with a column for each of Filament's abilities its resources have, an empty
    cell where a resource lacks one, and a resource's other boxes after the columns. A page or a widget with one
    box, and a custom permission, is its box in front of its name, in a strip below the table. The tree's partial
    includes it when the matrix is set, with $isReadOnly and $compact. Only the templates of a row are here: the
    ones every layout shares are in the tree's partial.

    Each spacing is written out whole twice: Filament's own, a table's, where $compact is false, and the tighter
    one where it is true. Nothing but the spacing differs between the two.
--}}
@php
    use Filament\Infolists\View\Components\IconEntryComponent\IconComponent;
    use Filament\Infolists\View\InfolistsIconAlias;
    use Filament\Support\Icons\Heroicon;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;

    use function Filament\Support\generate_icon_html;
@endphp

{{-- A group's rows: the table, which scrolls sideways inside its group when it is wider than the page, and the strip below it. The script puts a heading per column between the two cells of the heading row, and leaves out a table or a strip nothing went into. --}}
<template x-ref="rows">
    <div x-ignore>
        <div class="overflow-x-auto" data-table>
            <table class="w-full text-sm">
                <thead>
                    <tr data-heads>
                        <th scope="col" class="{{ $compact ? 'px-3 py-2' : 'px-3 py-3.5' }} w-56 min-w-56"><span class="fi-sr-only">{{ __('fin-protector::roles.form.name') }}</span></th>
                        <td class="w-full"></td>
                    </tr>
                </thead>
            </table>
        </div>
        <div class="flex flex-wrap items-start gap-x-6 gap-y-2 border-t border-gray-200 first:border-t-0 dark:border-white/10 {{ $compact ? 'px-3 py-3' : 'px-3 py-4' }}" data-singles></div>
    </div>
</template>

{{-- The heading of a column: the script writes the ability's word in. A long one wraps. --}}
<template x-ref="head">
    <th scope="col" class="{{ $compact ? 'px-1 py-2' : 'px-3 py-3.5' }} w-14 min-w-14 text-center align-bottom text-xs leading-4 font-medium text-gray-500 dark:text-gray-400"></th>
</template>

{{-- A row: the row's checkbox, its name, its badges and its notes in the first cell, then a cell per column, which the script puts in, then its other boxes, with their labels, in the last cell. --}}
<template x-ref="row">
    <tbody role="group" class="border-t border-gray-200 dark:border-white/10" data-fin-protector-row>
        <tr class="align-top" data-cells>
            <td class="{{ $compact ? 'px-3 py-2' : 'px-3 py-3.5' }}">
                <div class="flex items-start gap-x-2">
                    {{-- The row's own checkbox goes here. A row with one box to tick keeps the empty place, so the names stand in one column. --}}
                    @unless ($isReadOnly)
                        <span class="flex h-5 w-4 shrink-0 items-center" data-check></span>
                    @endunless
                    <div class="grid min-w-0 gap-y-1">
                        <div class="flex flex-wrap items-start gap-x-2 gap-y-1 text-sm font-medium text-gray-950 dark:text-white" data-label><span></span></div>
                        <div class="grid gap-y-1" data-notes></div>
                    </div>
                </div>
            </td>
            <td class="{{ $compact ? 'px-3 py-2' : 'px-3 py-3.5' }}">
                <div class="flex flex-wrap [&>[data-widget]]:basis-full [&>[data-widget]]:justify-items-start {{ $compact ? 'gap-x-4 gap-y-1' : 'gap-4' }}" data-boxes></div>
            </td>
        </tr>
    </tbody>
</template>

{{-- A box in its column, centred. Its label is read aloud only: the heading says it, and an entry's own word for the ability is still the box's name. --}}
<template x-ref="cell">
    <td class="{{ $compact ? 'px-1 py-2' : 'px-3 py-4' }}">
        <div class="flex justify-center">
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
        </div>
    </td>
</template>

{{-- The cell of a column a row has no box in, or whose box a search hides. --}}
<template x-ref="gap">
    <td></td>
</template>

{{-- Under a row, in a row of its own: the class of a row that shares its label, the policy's detail with debug on, and why a box nobody can tick cannot be, so its cell keeps only the box. The script sets how many cells it spans. --}}
<template x-ref="detail-row">
    <tr>
        <td class="{{ $compact ? 'pb-2' : 'pb-4' }} pe-3 {{ $isReadOnly ? 'ps-3' : 'ps-9' }}"></td>
    </tr>
</template>

{{-- The boxes of a resource's widgets, one a line: a row of its own under the row's cells, beside its name, which spans both. The script puts the boxes in and sets how many cells it spans. --}}
<template x-ref="widget-row">
    <tr>
        <td class="{{ $compact ? 'px-3 pb-2' : 'px-3 pb-3.5' }}">
            <div class="grid justify-items-start {{ $compact ? 'gap-y-1' : 'gap-4' }}" data-widgets></div>
        </td>
    </tr>
</template>

{{-- A package's heading in the table, in a row of its own over every cell, before the first of its rows there. The script puts the heading in and sets how many cells it spans. --}}
<template x-ref="package-row">
    <tbody class="border-t border-gray-200 dark:border-white/10">
        <tr>
            <td class="{{ $compact ? 'px-3 py-2' : 'px-3 py-3' }}"></td>
        </tr>
    </tbody>
</template>

{{-- A page or a widget with one box: the box in front of its name and its badges, its label read aloud only. --}}
<template x-ref="single">
    <div role="group" class="grid gap-y-1" data-fin-protector-row>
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

{{-- A custom permission: its box, whose label is its name. --}}
<template x-ref="custom">
    <div class="flex flex-wrap gap-x-4 gap-y-1" data-fin-protector-row></div>
</template>

{{-- A box with its label, after the columns and in the strip. --}}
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
