{{--
    The permission tree, for the role form's field and for the role's view page. What it is handed:
    $tree, $collisions, $findings, $isShowingDeclarationMistakes, $unlisted, $fieldLabel, $state (the
    script's state, as a JavaScript expression), $isDisabled, $isReadOnly (the view page: an icon in
    place of each box, and no box to tick), $openUpTo, $openTab, $layout (a TreeLayout: whose partial
    draws the rows), $compact (the tighter spacing in place of Filament's) and $key.
--}}
@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\Icons\Heroicon;
    use Filament\Tables\View\TablesIconAlias;

    $selectAll = __('filament-forms::components.checkbox_list.actions.select_all.label');
    $deselectAll = __('filament-forms::components.checkbox_list.actions.deselect_all.label');
    $openAll = __('fin-protector::editor.open_all');
    $closeAll = __('fin-protector::editor.close_all');
    $all = __('filament-tables::table.filters.multi_select.placeholder');
    $hasTabs = count($tree['sections']) > 1;
    // What each filter offers, as [value, name]: the types and the packages the tree has. The app is the empty name.
    $filters = [
        'types' => [__('fin-protector::editor.filters.type'), array_map(fn (string $type): array => [$type, __('fin-protector::editor.filters.types.'.$type)], $tree['types'])],
        'packages' => [__('fin-protector::editor.filters.package'), array_map(fn (string $package): array => [$package, $package === '' ? __('fin-protector::editor.filters.app') : $package], $tree['packages'])],
    ];
@endphp

{{-- The page keeps its scrollbar's place while the tree is in it: a tab, a filter or a search that leaves the page shorter than the window would take the scrollbar away and move the whole page, its top bar too, sideways. --}}
<div class="fin-protector-permissions grid grid-cols-1 gap-y-4 [html:has(&)]:[scrollbar-gutter:stable]">
    {{-- What a collision means for the boxes. The same with debug on or off. --}}
    @if ($collisions !== [])
        <x-filament::section
            collapsible
            collapsed
            compact
            heading-tag="h3"
            icon="heroicon-o-exclamation-triangle"
            icon-color="warning"
            data-fin-protector-notice="collisions"
            :heading="trans_choice('fin-protector::editor.collisions.heading', count($collisions), ['count' => count($collisions)])"
        >
            <ul class="grid gap-y-3 text-sm">
                @foreach ($collisions as $collision)
                    <li>
                        <p>{{ trans_choice($collision['line'], $collision['count'], $collision['parameters']) }}</p>
                        <ul class="text-xs text-gray-500 dark:text-gray-400">
                            @foreach ($collision['sources'] as $source)
                                <li>{{ $source }}</li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    {{-- For the developer, and only with debug on: the declaration mistakes, and how to fix a collision. --}}
    @if ($isShowingDeclarationMistakes && ($findings !== [] || $collisions !== []))
        <x-filament::section
            collapsible
            collapsed
            compact
            secondary
            heading-tag="h3"
            icon="heroicon-o-information-circle"
            data-fin-protector-notice="findings"
            :heading="$findings === [] ? __('fin-protector::editor.findings.none') : trans_choice('fin-protector::editor.findings.heading', count($findings), ['count' => count($findings)])"
        >
            <div class="grid gap-y-3 text-xs">
                @if ($findings !== [])
                    <ul class="grid gap-y-1">
                        @foreach ($findings as $finding)
                            <li>{{ $finding->type->value }} · {{ $finding->subject }}@if ($finding->panel) · {{ $finding->panel }}@endif</li>
                        @endforeach
                    </ul>
                @endif

                @if ($collisions !== [])
                    <div class="grid gap-y-1">
                        <p class="font-medium">{{ __('fin-protector::editor.collisions.fix.heading') }}</p>
                        <ul class="grid gap-y-1">
                            @foreach ($collisions as $collision)
                                <li>{{ __($collision['fix'], $collision['parameters']) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </x-filament::section>
    @endif

    <div
        x-load
        x-load-src="{{ FilamentAsset::getAlpineComponentSrc('permissions-field', 'finity-labs/fin-protector') }}"
        x-data="finProtectorPermissionsField({
                    state: {!! $state !!},
                    tree: @js($tree),
                    isDisabled: @js($isDisabled),
                    openUpTo: @js($openUpTo),
                    openTab: @js($openTab),
                })"
        x-id="['fin-protector-group']"
        x-on:change="tick($event)"
        wire:ignore
        wire:key="{{ $key }}"
        data-fin-protector-tree
        class="grid grid-cols-1 {{ $compact ? 'gap-y-4' : 'gap-y-6' }}"
    >
        <div class="flex flex-wrap items-center {{ $compact ? 'gap-x-4 gap-y-2' : 'gap-4' }}" data-fin-protector-toolbar>
            {{-- Filament's table search field, copied from its view as that view asks, and bound to the script: it filters what already travelled and sends nothing. --}}
            <div x-id="['input']" class="grow" data-fin-protector-search>
                <label x-bind:for="$id('input')" class="fi-sr-only">{{ __('filament-tables::table.fields.search.label') }}</label>

                <x-filament::input.wrapper inline-prefix :prefix-icon="Heroicon::MagnifyingGlass" :prefix-icon-alias="TablesIconAlias::SEARCH_FIELD">
                    <x-filament::input
                        type="search"
                        autocomplete="off"
                        maxlength="1000"
                        inline-prefix
                        :placeholder="__('filament-tables::table.fields.search.placeholder')"
                        x-bind:id="$id('input')"
                        x-on:input.debounce.150ms="search($event.target.value)"
                        x-on:keydown.enter.prevent=""
                    />
                </x-filament::input.wrapper>
            </div>

            {{-- Two filters, each Filament's dropdown with its checkboxes and the look of its select. Not a field of the form: they filter what travelled, send nothing, and work on a page whose form is disabled. --}}
            @foreach ($filters as $filter => [$name, $options])
                <x-filament::dropdown placement="bottom-start" :menu="false" data-fin-protector-filter="{{ $filter }}">
                    <x-slot name="trigger">
                        <x-filament::input.wrapper inline-prefix :prefix="$name">
                            <div class="fi-select-input">
                                <div class="fi-select-input-ctn">
                                    <button type="button" class="fi-select-input-btn" aria-haspopup="true">
                                        <span class="fi-select-input-value-ctn">
                                            {{-- "All" while nothing in it is ticked, else a gray badge with how many are. Both stand in one cell with an invisible badge at the count of its choices, so the button keeps one width. The names ticked are in the dropdown only. --}}
                                            <span class="fi-select-input-value-label inline-grid" data-fin-protector-filter-value>
                                                <span x-bind:class="{ invisible: ticked({{ $filter }}) > 0 }" class="col-start-1 row-start-1">{{ $all }}</span>
                                                <span x-bind:class="{ invisible: ticked({{ $filter }}) === 0 }" class="invisible col-start-1 row-start-1">
                                                    <x-filament::badge size="sm" color="gray"><span x-text="ticked({{ $filter }})" class="tabular-nums"></span></x-filament::badge>
                                                </span>
                                                <span class="invisible col-start-1 row-start-1" aria-hidden="true" data-fin-protector-filter-sizer>
                                                    <x-filament::badge size="sm" color="gray"><span class="tabular-nums">{{ count($options) }}</span></x-filament::badge>
                                                </span>
                                            </span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </x-filament::input.wrapper>
                    </x-slot>

                    <x-filament::dropdown.list>
                        @foreach ($options as [$value, $label])
                            <label class="fi-dropdown-list-item">
                                <x-filament::input.checkbox x-model="{{ $filter }}" :value="$value" />
                                <span class="fi-dropdown-list-item-label">{{ $label }}</span>
                            </label>
                        @endforeach
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            @endforeach

            {{-- A count reads figures, left to right in every language, and keeps one width: the widest figures stand invisible in its cell, with figures of one width, so a tick or another tab moves nothing beside it. A screen reader reads the sentence in place of the figures. --}}
            <span class="inline-grid text-sm text-gray-500 tabular-nums dark:text-gray-400" data-fin-protector-count-width>
                <span x-text="count(scopes.all)" class="col-start-1 row-start-1" dir="ltr" aria-hidden="true" data-fin-protector-count="all"></span>
                <span x-text="widest()" class="invisible col-start-1 row-start-1" dir="ltr" aria-hidden="true"></span>
                <span x-text="sentence(scopes.all)" class="fi-sr-only"></span>
            </span>

            {{-- Read only as the second half of the role link's name: "Select all Permissions". --}}
            <span class="fi-sr-only" x-bind:id="$id('fin-protector-group') + '-field'" data-fin-protector-field-name>{{ $fieldLabel }}</span>

            <template x-if="! isDisabled">
                <x-filament::link
                    tag="button"
                    size="sm"
                    color="gray"
                    x-show="canAct(scopes.all)"
                    x-on:click="bulk(scopes.all)"
                    x-bind:aria-labelledby="$id('fin-protector-group') + '-bulk-all ' + $id('fin-protector-group') + '-field'"
                    data-fin-protector-bulk="all"
                >
                    {{-- Both texts in one cell, the one not shown kept invisible, so the link keeps the longer one's width. --}}
                    <span class="inline-grid" data-fin-protector-width>
                        <span class="col-start-1 row-start-1" x-bind:id="$id('fin-protector-group') + '-bulk-all'" x-text="allTicked(scopes.all) ? @js($deselectAll) : @js($selectAll)"></span>
                        <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $selectAll }}</span>
                        <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $deselectAll }}</span>
                    </span>
                </x-filament::link>
            </template>
        </div>

        <p class="text-sm text-gray-500 dark:text-gray-400" role="status" aria-live="polite" aria-atomic="true" data-fin-protector-empty>
            <span x-show="isOpenTabEmpty()" x-cloak>{{ __('filament-forms::components.select.no_search_results_message') }}</span>
        </p>

        {{-- A tab per panel and one for General, with no bar when there is one. Switched here, with no request. No tab is hidden, so none moves: one a search or a filter leaves nothing reads 0 and is dimmed, and a click still opens it. --}}
        @if ($hasTabs)
            <x-filament::tabs :label="$fieldLabel" data-fin-protector-tabs>
                <template x-for="(section, sectionIndex) in sections" :key="section.label">
                    <x-filament::tabs.item
                        alpine-active="tab === sectionIndex"
                        x-on:click="tab = sectionIndex"
                        x-bind:aria-current="tab === sectionIndex ? 'true' : 'false'"
                        x-bind:style="isShown(scopes.sections[sectionIndex]) ? '' : 'opacity: 0.45'"
                        data-fin-protector-tab
                    >
                        <span x-text="section.label"></span>

                        {{-- The badge keeps the width of the most it can read, its section's count of keys, so the centred bar does not move. --}}
                        <x-slot name="badge">
                            <x-filament::badge size="sm">
                                <span class="inline-grid tabular-nums">
                                    <span x-text="badge(sectionIndex)" class="col-start-1 row-start-1" data-fin-protector-badge></span>
                                    <span x-text="scopes.sections[sectionIndex].keys.length" class="invisible col-start-1 row-start-1" aria-hidden="true"></span>
                                </span>
                            </x-filament::badge>
                        </x-slot>
                    </x-filament::tabs.item>
                </template>
            </x-filament::tabs>
        @endif

        <template x-for="(section, sectionIndex) in sections" :key="section.label">
            <section class="grid grid-cols-1 gap-y-2" x-show="tab === sectionIndex" data-fin-protector-section>
                <div class="flex flex-wrap items-center gap-x-4">
                    {{-- With tabs the tab names the panel, so the heading is there only for what is read aloud. --}}
                    <h3 class="{{ $hasTabs ? 'fi-sr-only' : 'grow text-base font-semibold text-gray-950 dark:text-white' }}" x-text="section.label" x-bind:id="$id('fin-protector-group') + '-section-' + sectionIndex"></h3>

                    <span class="inline-grid text-sm text-gray-500 tabular-nums dark:text-gray-400" data-fin-protector-count-width>
                        <span x-text="count(scopes.sections[sectionIndex])" class="col-start-1 row-start-1" dir="ltr" aria-hidden="true" data-fin-protector-count="section"></span>
                        <span x-text="widest()" class="invisible col-start-1 row-start-1" dir="ltr" aria-hidden="true"></span>
                        <span x-text="sentence(scopes.sections[sectionIndex])" class="fi-sr-only"></span>
                    </span>

                    <template x-if="! isDisabled">
                        <x-filament::link
                            tag="button"
                            size="sm"
                            color="gray"
                            x-show="canAct(scopes.sections[sectionIndex])"
                            x-on:click="bulk(scopes.sections[sectionIndex])"
                            x-bind:aria-labelledby="$id('fin-protector-group') + '-bulk-section-' + sectionIndex + ' ' + $id('fin-protector-group') + '-section-' + sectionIndex"
                            data-fin-protector-bulk="section"
                        >
                            <span class="inline-grid" data-fin-protector-width>
                                <span class="col-start-1 row-start-1" x-bind:id="$id('fin-protector-group') + '-bulk-section-' + sectionIndex" x-text="allTicked(scopes.sections[sectionIndex]) ? @js($deselectAll) : @js($selectAll)"></span>
                                <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $selectAll }}</span>
                                <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $deselectAll }}</span>
                            </span>
                        </x-filament::link>
                    </template>

                    <x-filament::link tag="button" size="sm" color="gray" x-show="groups(sectionIndex).length > 0" x-on:click="toggleAll(sectionIndex)" data-fin-protector-toggle-all>
                        <span class="inline-grid" data-fin-protector-width>
                            <span class="col-start-1 row-start-1" x-text="allOpen(sectionIndex) ? @js($closeAll) : @js($openAll)"></span>
                            <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $openAll }}</span>
                            <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $closeAll }}</span>
                        </span>
                    </x-filament::link>
                </div>

                <template x-for="group in section.groups" :key="group.id">
                    <div class="rounded-lg border border-gray-200 dark:border-white/10" x-show="isShown(scopes.groups[group.id])" data-fin-protector-group-box>
                        <template x-if="group.label !== null">
                            <div class="flex flex-wrap items-center gap-x-4 pe-3">
                                <h4 class="grow">
                                    <button
                                        type="button"
                                        class="flex w-full items-center gap-x-2 px-3 py-2 text-start text-sm font-medium text-gray-950 dark:text-white"
                                        x-on:click="toggle(group.id)"
                                        x-bind:aria-expanded="isOpen(group.id).toString()"
                                        x-bind:aria-controls="$id('fin-protector-group') + '-' + group.id"
                                        data-fin-protector-group
                                    >
                                        <span class="transition" x-bind:class="isOpen(group.id) || '-rotate-90'">
                                            <x-filament::icon icon="heroicon-m-chevron-down" class="size-5 text-gray-400 dark:text-gray-500" />
                                        </span>
                                        <span x-text="group.label" x-bind:id="$id('fin-protector-group') + '-label-' + group.id"></span>
                                        <template x-if="group.package">
                                            <x-filament::badge size="sm" color="gray" icon="heroicon-m-cube"><span x-text="group.package"></span></x-filament::badge>
                                        </template>
                                    </button>
                                </h4>

                                <span class="inline-grid text-sm text-gray-500 tabular-nums dark:text-gray-400" data-fin-protector-count-width>
                                    <span x-text="count(scopes.groups[group.id])" class="col-start-1 row-start-1" dir="ltr" aria-hidden="true" data-fin-protector-count="group"></span>
                                    <span x-text="widest()" class="invisible col-start-1 row-start-1" dir="ltr" aria-hidden="true"></span>
                                    <span x-text="sentence(scopes.groups[group.id])" class="fi-sr-only"></span>
                                </span>

                                <template x-if="! isDisabled">
                                    <x-filament::link
                                        tag="button"
                                        size="sm"
                                        color="gray"
                                        x-show="canAct(scopes.groups[group.id])"
                                        x-on:click="bulk(scopes.groups[group.id])"
                                        x-bind:aria-labelledby="$id('fin-protector-group') + '-bulk-' + group.id + ' ' + $id('fin-protector-group') + '-label-' + group.id"
                                        data-fin-protector-bulk="group"
                                    >
                                        <span class="inline-grid" data-fin-protector-width>
                                            <span class="col-start-1 row-start-1" x-bind:id="$id('fin-protector-group') + '-bulk-' + group.id" x-text="allTicked(scopes.groups[group.id]) ? @js($deselectAll) : @js($selectAll)"></span>
                                            <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $selectAll }}</span>
                                            <span class="invisible col-start-1 row-start-1" aria-hidden="true">{{ $deselectAll }}</span>
                                        </span>
                                    </x-filament::link>
                                </template>
                            </div>
                        </template>

                        {{-- Always in the page. The script fills it while the group is open and empties it when it closes. --}}
                        <div
                            x-bind:id="$id('fin-protector-group') + '-' + group.id"
                            x-effect="draw($el, group, group.label === null || isOpen(group.id))"
                            data-fin-protector-list
                        ></div>
                    </div>
                </template>
            </section>
        </template>

        {{-- What the script clones. Every class name is here or in the layout's partial, so the host's theme finds it. The layout's partial holds the templates of a row: where its boxes stand is what differs between the layouts. --}}
        @include('fin-protector::partials.layouts.'.$layout->value, [
            'isReadOnly' => $isReadOnly,
            'compact' => $compact,
        ])

        {{-- The lines under a row. One template per kind, so each kind keeps its own classes. --}}
        <template x-ref="description">
            <p class="text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="description"></p>
        </template>

        <template x-ref="source">
            <p class="font-mono text-xs break-all text-gray-500 dark:text-gray-400" data-fin-protector-note="class"></p>
        </template>

        {{-- What a row shares: Filament's gray badge with an icon and the word, which the keyboard reaches, its lines in Filament's tooltip and read aloud. The script puts one line in per shared sentence, then starts the tooltip, which reads them as it starts. --}}
        <template x-ref="shared">
            <span
                tabindex="0"
                class="inline-flex w-fit rounded-md outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                x-tooltip="{ content: $el.querySelector('[data-lines]').innerHTML, theme: $store.theme, allowHTML: true }"
                data-fin-protector-tip
                data-fin-protector-note="shared"
            >
                <x-filament::badge size="sm" color="gray" icon="heroicon-m-square-2-stack">{{ __('fin-protector::editor.shared.label') }}</x-filament::badge>
                <span class="fi-sr-only" data-lines></span>
            </span>
        </template>

        <template x-ref="shared-line"><span class="block"></span></template>

        <template x-ref="detail">
            <p class="font-mono text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="detail"></p>
        </template>

        {{-- A mark: its badge, which the keyboard reaches, with its sentence in Filament's tooltip and read aloud. --}}
        @foreach (['none', 'none-strict', 'custom', 'unenforced'] as $mark)
            <template x-ref="mark-{{ $mark }}">
                <p class="flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="mark" data-fin-protector-mark="{{ $mark }}">
                    <x-filament::badge size="sm" :color="$mark === 'custom' ? 'info' : 'warning'" :tooltip="__('fin-protector::editor.marks.'.$mark.'.text')" tabindex="0" class="outline-none focus-visible:ring-2 focus-visible:ring-primary-500" data-fin-protector-tip>{{ __('fin-protector::editor.marks.'.$mark.'.label') }}</x-filament::badge>
                    <span class="fi-sr-only">{{ __('fin-protector::editor.marks.'.$mark.'.text') }}</span>
                </p>
            </template>
        @endforeach

        {{-- Under the row that opens a panel, while its box is not ticked and another box of the tab is: the script shows and hides it as the boxes change, with no request. --}}
        <template x-ref="closed">
            <p class="text-xs font-medium text-warning-600 dark:text-warning-400" data-fin-protector-note="closed" role="status" hidden>{{ __('fin-protector::editor.access.closed') }}</p>
        </template>

        {{-- The row's checkbox: two states, ticked when every box it acts on is. Named "Select all" with the row's name. --}}
        <template x-ref="bulk">
            <span class="flex" data-fin-protector-bulk="row">
                <x-filament::input.checkbox />
                <span class="fi-sr-only" data-select>{{ $selectAll }}</span>
            </span>
        </template>

        {{-- What a count reads: the figures, the same in every language, and the sentence a screen reader reads in their place, how many are selected in the editor or how many the role holds on its view page. --}}
        <template x-ref="counts">
            <span data-count="figures">:selected / :total</span>
            <span data-count="sentence">{{ __($isReadOnly ? 'fin-protector::editor.count_held' : 'fin-protector::editor.count') }}</span>
        </template>

        <template x-ref="page">
            <span data-fin-protector-type="page"><x-filament::badge size="sm" color="gray">{{ __('fin-protector::editor.types.page') }}</x-filament::badge></span>
        </template>

        <template x-ref="widget">
            <span data-fin-protector-type="widget"><x-filament::badge size="sm" color="gray">{{ __('fin-protector::editor.types.widget') }}</x-filament::badge></span>
        </template>

        {{-- A package's heading, over its rows in a group that holds the rows of more than one source: its short Composer name, which the script writes in. It spans a line of the grid or the strip it stands in. --}}
        <template x-ref="package-head">
            <h5 class="col-span-full flex basis-full items-center gap-x-1.5 text-sm font-medium text-gray-950 dark:text-white" data-fin-protector-package>
                <x-filament::icon icon="heroicon-m-cube" class="size-4 text-gray-400 dark:text-gray-500" />
                <span data-package></span>
            </h5>
        </template>

        {{-- Why a box cannot be ticked, beside the box: for a row with no lines under it, a custom permission or a page or a widget of one box. --}}
        <template x-ref="reason">
            <p class="text-xs text-gray-500 dark:text-gray-400" data-fin-protector-reason></p>
        </template>

        {{-- Why a box cannot be ticked, as a line under its row where the row has lines under it, so its cell or place keeps only the box: the box's own label, then the reason, with a space between them and nothing else. The script writes both in. --}}
        <template x-ref="reason-line">
            <p class="text-xs" data-fin-protector-note="reason">
                <span class="font-medium text-gray-500 dark:text-gray-400" data-fin-protector-reason-label></span>
                <span class="text-gray-500 dark:text-gray-400" data-fin-protector-reason></span>
            </p>
        </template>

        <template x-ref="reasons">
            <span data-reason="character">{{ __('fin-protector::editor.disabled.character') }}</span>
            <span data-reason="length">{{ __('fin-protector::editor.disabled.length') }}</span>
            <span data-reason="empty">{{ __('fin-protector::editor.disabled.empty') }}</span>
            <span data-reason="digits">{{ __('fin-protector::editor.disabled.digits') }}</span>
            <span data-reason="case">{{ __('fin-protector::editor.disabled.case') }}</span>
        </template>
    </div>

    @if ($unlisted !== [])
        <x-filament::section
            collapsible
            collapsed
            compact
            secondary
            heading-tag="h3"
            data-fin-protector-notice="unlisted"
            :heading="trans_choice('fin-protector::editor.unlisted', count($unlisted), ['count' => count($unlisted)])"
        >
            <ul class="grid gap-y-1 text-sm">
                @foreach ($unlisted as $name)
                    <li>{{ $name }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</div>
