@php
    $tree = $getTree();
    $isDisabled = $isDisabled();
    $openUpTo = $getOpenGroupsUpTo();
    $openTab = $getOpenTab();
    $layout = $getTreeLayout();
    $compact = $isCompactTree();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @include('fin-protector::partials.permission-tree', [
        'tree' => $tree,
        'collisions' => $getCollisionLines(),
        'findings' => $getFindings(),
        'isShowingDeclarationMistakes' => $isShowingDeclarationMistakes(),
        'unlisted' => $getUnlistedNames(),
        'fieldLabel' => strip_tags((string) $getLabel()),
        'state' => '$wire.$entangle('.\Illuminate\Support\Js::from($getStatePath()).', false)',
        'isDisabled' => $isDisabled,
        'isReadOnly' => false,
        'openUpTo' => $openUpTo,
        'openTab' => $openTab,
        'layout' => $layout,
        'compact' => $compact,
        'key' => $getLivewireKey().'.'.substr(md5(json_encode([$tree, $isDisabled, $openUpTo, $layout->value, $compact])), 0, 16),
    ])
</x-dynamic-component>
