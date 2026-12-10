<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Default abilities
    |--------------------------------------------------------------------------
    |
    | Every resource starts with these. The four soft-delete abilities
    | (restore, restoreAny, forceDelete, forceDeleteAny) are added when the
    | resource's model uses SoftDeletes. Anything else, replicate and reorder
    | included, is added on the resource or under "overrides" below.
    |
    | A list in your published file replaces this one whole.
    |
    */
    'default_abilities' => ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'],

    /*
    |--------------------------------------------------------------------------
    | Exclude
    |--------------------------------------------------------------------------
    |
    | Class names and custom permission keys to leave out, each written
    | exactly as it is registered. No patterns. An excluded class gets no
    | row, and what it declares doesn't count towards its model's abilities.
    |
    */
    'exclude' => [
        // App\Filament\Resources\Drafts\DraftResource::class,
        // 'acme.export',
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom permissions
    |--------------------------------------------------------------------------
    |
    | Permissions that belong to no resource, page or widget, by key. The key
    | is stored exactly as written. An entry with the same key as one a
    | plugin declares replaces that plugin's label, group or description.
    |
    */
    'custom' => [
        // 'impersonate-users' => ['label' => 'Impersonate users', 'group' => 'Administration'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Overrides
    |--------------------------------------------------------------------------
    |
    | Changes for a class you can't edit, by class name. An entry takes the
    | same fields as the #[Permissions] attribute: add, only, except, group,
    | label, description and key. Its only, except and add act on what the
    | class ended up with. For a page or widget, the entry is also what
    | lists it.
    |
    */
    'overrides' => [
        // Vendor\Package\Resources\MediaResource::class => ['group' => 'Content', 'except' => ['deleteAny']],
    ],
];
