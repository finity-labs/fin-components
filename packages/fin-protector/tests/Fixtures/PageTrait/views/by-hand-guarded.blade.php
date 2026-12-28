<x-filament-panels::page>
    <p>hand-page-drawn</p>
    @if (\FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\LooseStats::canView())
        @livewire(\FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\LooseStats::class)
    @endif
</x-filament-panels::page>
