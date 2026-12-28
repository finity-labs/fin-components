{{-- The Roles list's share: what a role holds of what the editor offers on its guard. The column hands $every, $held and $total. --}}
@php
    $width = $total > 0 ? (int) min(100, max(0, round(100 * $held / $total))) : 0;
@endphp
<div class="px-3 py-4">
    @if ($every)
        {{-- The super admin role: words, and no count. --}}
        <span class="text-sm text-gray-700 dark:text-gray-200">{{ __('fin-protector::roles.super_admin.every') }}</span>
    @else
        <div class="grid w-56 gap-y-1.5">
            {{-- Figures only, left to right in every language. A screen reader reads the sentence in their place. --}}
            <span class="text-sm text-gray-700 tabular-nums dark:text-gray-200" dir="ltr" aria-hidden="true">{{ $held }} / {{ $total }}</span>
            <span class="fi-sr-only">{{ __('fin-protector::editor.count_held', ['selected' => $held, 'total' => $total]) }}</span>
            <span class="block h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" aria-hidden="true"><span style="width: {{ $width }}%" class="block h-full rounded-full bg-primary-500"></span></span>
        </div>
    @endif
</div>
