@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\Icons\Heroicon;
    use Filament\Tables\View\TablesIconAlias;

    $tree = $getTree();
    $collisions = $getCollisionLines();
    $findings = $getFindings();
    $isShowingDeclarationMistakes = $isShowingDeclarationMistakes();
    $unlisted = $getUnlistedNames();
    $selectAll = __('filament-forms::components.checkbox_list.actions.select_all.label');
    $deselectAll = __('filament-forms::components.checkbox_list.actions.deselect_all.label');
    $key = $getLivewireKey().'.'.substr(md5(json_encode([$tree, $isDisabled(), $getOpenGroupsUpTo()])), 0, 16);
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="fin-protector-permissions grid gap-y-4">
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
                        state: $wire.$entangle(@js($getStatePath()), false),
                        tree: @js($tree),
                        isDisabled: @js($isDisabled()),
                        openUpTo: @js($getOpenGroupsUpTo()),
                    })"
            x-id="['fin-protector-group']"
            x-on:change="tick($event)"
            x-on:click="press($event)"
            wire:ignore
            wire:key="{{ $key }}"
            data-fin-protector-tree
            class="grid gap-y-6"
        >
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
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

                <span class="text-sm text-gray-500 dark:text-gray-400" x-text="count(scopes.all)" data-fin-protector-count="all"></span>

                {{-- Read only as the second half of the role link's name: "Select all Permissions". --}}
                <span class="fi-sr-only" x-bind:id="$id('fin-protector-group') + '-field'" data-fin-protector-field-name>{{ strip_tags((string) $getLabel()) }}</span>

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
                        <span x-bind:id="$id('fin-protector-group') + '-bulk-all'" x-text="allTicked(scopes.all) ? @js($deselectAll) : @js($selectAll)"></span>
                    </x-filament::link>
                </template>

                <x-filament::link tag="button" size="sm" color="gray" x-on:click="toggleAll()" data-fin-protector-toggle-all>
                    <span x-text="allOpen() ? @js(__('fin-protector::editor.close_all')) : @js(__('fin-protector::editor.open_all'))"></span>
                </x-filament::link>
            </div>

            <p class="text-sm text-gray-500 dark:text-gray-400" role="status" aria-live="polite" aria-atomic="true" data-fin-protector-empty>
                <span x-show="isSearching() && scopes.all.shown().length === 0 && ! anyShown()" x-cloak>{{ __('filament-forms::components.select.no_search_results_message') }}</span>
            </p>

            <template x-for="(section, sectionIndex) in sections" :key="section.label">
                <section class="grid gap-y-2" x-show="isShown(scopes.sections[sectionIndex])" data-fin-protector-section>
                    <div class="flex flex-wrap items-center gap-x-4">
                        <h3 class="grow text-base font-semibold text-gray-950 dark:text-white" x-text="section.label" x-bind:id="$id('fin-protector-group') + '-section-' + sectionIndex"></h3>

                        <span class="text-sm text-gray-500 dark:text-gray-400" x-text="count(scopes.sections[sectionIndex])" data-fin-protector-count="section"></span>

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
                                <span x-bind:id="$id('fin-protector-group') + '-bulk-section-' + sectionIndex" x-text="allTicked(scopes.sections[sectionIndex]) ? @js($deselectAll) : @js($selectAll)"></span>
                            </x-filament::link>
                        </template>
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
                                        </button>
                                    </h4>

                                    <span class="text-sm text-gray-500 dark:text-gray-400" x-text="count(scopes.groups[group.id])" data-fin-protector-count="group"></span>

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
                                            <span x-bind:id="$id('fin-protector-group') + '-bulk-' + group.id" x-text="allTicked(scopes.groups[group.id]) ? @js($deselectAll) : @js($selectAll)"></span>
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

            {{-- What the script clones. Every class name is here, so the host's theme finds it. --}}
            <template x-ref="rows">
                <div class="grid gap-y-3 px-3 py-3" x-ignore></div>
            </template>

            <template x-ref="row">
                <div role="group" class="grid gap-x-4 gap-y-1 sm:grid-cols-[14rem_1fr]" data-fin-protector-row>
                    <div class="flex items-start gap-x-2 text-sm font-medium text-gray-950 dark:text-white" data-label><span></span></div>
                    <div class="flex flex-wrap gap-x-4 gap-y-1" data-boxes></div>
                    <div class="grid gap-y-1 sm:col-start-2" data-notes></div>
                </div>
            </template>

            <template x-ref="custom">
                <div class="flex flex-wrap gap-x-4 gap-y-1" data-fin-protector-row></div>
            </template>

            {{-- The lines under a row. One template per kind, so each kind keeps its own classes. --}}
            <template x-ref="description">
                <p class="text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="description"></p>
            </template>

            <template x-ref="source">
                <p class="font-mono text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="class"></p>
            </template>

            <template x-ref="shared">
                <p class="text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="shared"></p>
            </template>

            <template x-ref="detail">
                <p class="font-mono text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="detail"></p>
            </template>

            @foreach (['none', 'none-strict', 'custom'] as $mark)
                <template x-ref="mark-{{ $mark }}">
                    <p class="flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400" data-fin-protector-note="mark" data-fin-protector-mark="{{ $mark }}">
                        <x-filament::badge size="sm" :color="$mark === 'custom' ? 'info' : 'warning'">{{ __('fin-protector::editor.marks.'.$mark.'.label') }}</x-filament::badge>
                        <span>{{ __('fin-protector::editor.marks.'.$mark.'.text') }}</span>
                    </p>
                </template>
            @endforeach

            <template x-ref="bulk">
                <span data-fin-protector-bulk="row">
                    <x-filament::link tag="button" size="sm" color="gray">
                        <span data-select>{{ $selectAll }}</span>
                        <span data-deselect hidden>{{ $deselectAll }}</span>
                    </x-filament::link>
                </span>
            </template>

            <template x-ref="counts">
                <span data-count="plain">{{ __('fin-protector::editor.count') }}</span>
                <span data-count="shown">{{ __('fin-protector::editor.count_shown') }}</span>
            </template>

            <template x-ref="box">
                <div class="grid">
                    <label class="flex items-center gap-x-2 text-sm text-gray-700 dark:text-gray-200">
                        <x-filament::input.checkbox />
                        <span data-text></span>
                    </label>
                </div>
            </template>

            <template x-ref="page">
                <span data-fin-protector-type="page"><x-filament::badge size="sm" color="gray">{{ __('fin-protector::editor.types.page') }}</x-filament::badge></span>
            </template>

            <template x-ref="widget">
                <span data-fin-protector-type="widget"><x-filament::badge size="sm" color="gray">{{ __('fin-protector::editor.types.widget') }}</x-filament::badge></span>
            </template>

            <template x-ref="reason">
                <p class="text-xs text-gray-500 dark:text-gray-400" data-fin-protector-reason></p>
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
</x-dynamic-component>
