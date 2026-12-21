@php
    $tree = $getTree();
    $openUpTo = $getOpenGroupsUpTo();
    $layout = $getTreeLayout();
    $compact = $isCompactTree();
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @include('fin-protector::partials.permission-tree', [
        'tree' => $tree,
        'collisions' => $getCollisionLines(),
        'findings' => $getFindings(),
        'isShowingDeclarationMistakes' => $isShowingDeclarationMistakes(),
        'unlisted' => $getUnlistedNames(),
        'fieldLabel' => strip_tags((string) $getLabel()),
        'state' => \Illuminate\Support\Js::from($getHeldKeys())->toHtml(),
        'isDisabled' => true,
        'isReadOnly' => true,
        'openUpTo' => $openUpTo,
        'openTab' => $getOpenTab(),
        'layout' => $layout,
        'compact' => $compact,
        'key' => $getLivewireKey().'.'.substr(md5(json_encode([$tree, $openUpTo, $layout->value, $compact])), 0, 16),
    ])
</x-dynamic-component>
