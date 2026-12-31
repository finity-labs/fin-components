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
    | Exclude panels
    |--------------------------------------------------------------------------
    |
    | Ids of panels to leave out as a whole. Nothing on such a panel is read,
    | so it gets no rows. A role keeps the permissions it holds from there,
    | and the role form names them in its line about unlisted permissions.
    |
    */
    'exclude_panels' => [
        // 'customer',
    ],

    /*
    |--------------------------------------------------------------------------
    | Panels
    |--------------------------------------------------------------------------
    |
    | Settings for one panel, by panel id. Every panel has a permission that
    | opens it, with a key built from the key settings below. "access" names
    | another key, stored exactly as written, or is false for a panel that
    | has none. The plugin's accessPermission() wins over an entry here.
    |
    */
    'panels' => [
        // 'admin' => ['access' => 'open-admin'],
        // 'customer' => ['access' => false],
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
    | label, description, key and keys. Its only, except and add act on what
    | the class ended up with. For a page or widget, the entry is also what
    | lists it.
    |
    */
    'overrides' => [
        // Vendor\Package\Resources\MediaResource::class => ['group' => 'Content', 'except' => ['deleteAny']],
        // Vendor\Package\Pages\AuditLog::class => ['keys' => ['view' => 'view-audit-log']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Keys
    |--------------------------------------------------------------------------
    |
    | How a key is built. {folders} is the folders below Models (for a page
    | or widget, below Pages or Widgets), or below the namespace root for a
    | class in no such folder, led by the package's name for a class the app
    | does not own. They are joined with the text that follows {folders} in
    | the format, or with the text before it when the format ends with
    | {folders}. {model} is the model, or the page's or widget's class.
    | {ability} is the ability. A part that comes out empty takes its
    | separator with it.
    |
    | case changes folders and names only: kebab, snake, camel or pascal.
    | ability_case changes the ability only, with the same four. Left at
    | null, or left out, the ability stays as Laravel writes it: viewAny.
    | An exact key and a custom permission's key are never changed.
    |
    */
    'keys' => [
        'format' => '{folders}.{model}.{ability}',
        'case' => 'kebab',
        'ability_case' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ability labels
    |--------------------------------------------------------------------------
    |
    | Your own word for an ability, by ability. A value is plain text or a
    | translation key. It replaces Filament's word for one of the twelve
    | standard abilities, and names an ability you add wherever it is added
    | without a label.
    |
    */
    'ability_labels' => [
        // 'viewAny' => 'Browse',
        // 'publish' => 'permissions.publish',
    ],

    /*
    |--------------------------------------------------------------------------
    | Resolvers
    |--------------------------------------------------------------------------
    |
    | A class of yours for one of the four steps, by class name, or null for
    | the package's own. Your class implements the contract and can take the
    | package's class as a constructor argument to reuse it. A class under
    | keys replaces the format and both case settings above.
    |
    */
    'resolvers' => [
        'discovery' => null, // FinityLabs\FinProtector\Contracts\DiscoversPermissions
        'keys' => null,      // FinityLabs\FinProtector\Contracts\BuildsPermissionKeys
        'groups' => null,    // FinityLabs\FinProtector\Contracts\ResolvesGroups
        'labels' => null,    // FinityLabs\FinProtector\Contracts\ResolvesLabels
    ],

    /*
    |--------------------------------------------------------------------------
    | Editor
    |--------------------------------------------------------------------------
    |
    | How the role editor draws the permissions. layout is matrix, a table
    | per group with a column for each of Filament's abilities; list, each
    | row with its boxes after its name, as many a line as fit, Filament's
    | abilities in fixed places; or cards, a card per resource with its
    | boxes two a line. A TreeLayout case may stand for the word. compact
    | is true for the tighter spacing, which changes the spacing only, or
    | false for Filament's own. A value either does not know is reported,
    | in the editor with debug on, and the matrix or Filament's spacing is
    | drawn.
    |
    | On a panel that carries the plugin, its editorLayout() and
    | compactEditor() win over these two. compactEditor(null) leaves the
    | spacing to this file.
    |
    */
    'editor' => [
        'layout' => 'matrix',
        'compact' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Super admin
    |--------------------------------------------------------------------------
    |
    | The name of one role whose holders pass every check that goes through
    | Laravel's Gate, wherever it is asked: panels, jobs, commands and plain
    | routes. Gates that are no permission are among them. Everyone who holds
    | a role of exactly this name, on any guard, is a super admin from the
    | moment it stands here, so look at who holds the role first.
    |
    | With spatie's teams on, the setting gives nobody anything.
    |
    */
    'super_admin' => [
        // null: nobody passes every check.
        'role' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Check
    |--------------------------------------------------------------------------
    |
    | Findings of fin-protector:check that you have looked at and want so, by
    | type and subject. An accepted finding no longer fails the command and
    | is listed under -v. Any error or warning can be accepted, but for the
    | two about this list: an entry that matches nothing is a warning, and
    | so is an entry written wrong. A PHP comment beside an entry is the
    | place for the reason.
    |
    | The subject is what the command prints after the level. A key with no
    | row is named under -v, before its guard. The types are below, and
    | --json prints the type with each finding.
    |
    |   the model       no-policy, policy-not-in-force, policy-class-gone,
    |                   policy-not-made, call-outranked, not-checked
    |   the key         no-method, policy-method-not-public, stale-key,
    |                   answers-yes, no-row, row-in-another-spelling,
    |                   same-key, case-only, ability-name
    |   model::ability  no-method, for an ability with no key or several
    |   the role        no-super-admin-role, no-super-admin,
    |                   super-admin-with-teams
    |   the class       not-enforced, trait-not-called, misplaced-trait,
    |                   no-box, open-in-cluster
    |   the panel       not-enforced, no-box, panel-closed, panel-unheld,
    |                   users-refused, user-model-not-read
    |   the user model  no-filament-user
    |   as it is        every declaration mistake: the class, the key or
    |   printed         whatever else stands after the level
    |
    */
    'check' => [
        'accept' => [
            // 'no-policy' => [App\Models\Draft::class], // only the import writes these
            // 'no-method' => ['media.replicate'],
        ],
    ],
];
