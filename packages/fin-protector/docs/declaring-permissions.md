# Declaring permissions

How a resource, a page, a widget or a plugin tells Protector which permissions it has: the `#[Permissions]` attribute, the static methods, the config's `overrides` and `custom`, and what to leave out. In 0.1.0 a listed permission does nothing until your own code checks it; the last section shows how.

## What gets a row

The registry reads every panel. A row in the role editor stands for one class, on each panel that has it:

- **Every resource** gets a row, with nothing declared. Its abilities start from `default_abilities` (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`). A model that uses `SoftDeletes` adds `restore`, `restoreAny`, `forceDelete` and `forceDeleteAny`.
- **A page or a widget** gets a row only when it asks: it carries `#[Permissions]` (a bare one is enough), it has one of the static methods below, or the config names it under `overrides`. Its one ability is `view`. A `canAccess()` or `canView()` on the class does not list it.
- **A resource's own pages** (its list, create, edit and view pages) never get a row. The resource's abilities cover them.
- **Widgets** are read from the panel and from each resource's `getWidgets()`. A panel's widget sits in the editor under "Dashboard"; a widget only a resource shows sits in that resource's group.
- **Custom permissions**, which belong to no class, come from the config and from plugins ([below](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#custom-permissions)).

A model reached only through a relation manager has no resource, so it has no row. Use a custom permission for it.

Two resources on one model offer the same keys. Each gets a row, the two rows share their permissions, and ticking a box on one ticks it on the other. Leave one of them out with `exclude` if you want one row.

## Being listed enforces nothing

In 0.1.0 a box in the editor gives or takes away a Spatie permission row, and that is all. Nothing in the package checks it. What decides is your own code: the model's policy for a resource, `canAccess()` on a page, `canView()` on a widget. See [Writing the checks](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#writing-the-checks).

## The attribute

```php
use FinityLabs\FinProtector\Attributes\Permissions;

#[Permissions(add: ['publish' => 'Publish'])]
class PostResource extends Resource
{
    // ...
}
```

The row for `PostResource` now has the six default abilities and `publish`. With the shipped key settings its keys are `post.viewAny` to `post.deleteAny`, and `post.publish`.

The arguments, all optional:

| Argument | Type | What it does |
|---|---|---|
| `add` | list | Abilities to add: `'publish'`, or `'publish' => 'Publish'` with a label. |
| `only` | list | Keep only these of the abilities the class has. Resources only. |
| `except` | list | Drop these. Resources only. |
| `group` | string | The group the row sits in, in place of its navigation group. |
| `label` | string | The row's label, in place of the one Filament gives the class. |
| `description` | string | A line under the row's label. |
| `key` | string | Pins the base of every key of the class: `key: 'article'` gives `article.viewAny`. The ability still takes its case setting. |
| `keys` | map | Exact keys for single abilities, stored as written: `keys: ['view' => 'view-audit-log']`. |

Inside one declaration the lists act in this order: `only`, then `except`, then `add`. To offer an exact set of abilities, give `only` and `add` together:

```php
#[Permissions(only: ['viewAny', 'view'], add: ['resend'])]
```

A label, a group or a description is plain text or a translation key.

The package reads the attribute by reflection and never builds the object, so a class that carries it loads where the package is not installed. PHP does not inherit attributes; the package walks the parent classes and reads the nearest attribute as a whole. Positional arguments follow the order of the table.

## Resources

A resource's abilities are built in this order: `default_abilities`, the soft-delete abilities if its model has them, the class's own declaration, then its `overrides` entry in the config. Each step acts on what the one before left.

The key of a resource follows its model, not the resource class. A vendor model shown by a resource of your own keeps its package's name in front: Spatie's `Role` gives `laravel-permission.role.viewAny`. Pin a base with `key` to change that.

## Pages and widgets

```php
use FinityLabs\FinProtector\Attributes\Permissions;

#[Permissions]
class Settings extends Page
{
    // ...
}
```

This lists the page with one box, `view`, keyed `settings.view`. `add` gives it more boxes. `only` and `except` do nothing on a page or a widget, and are reported.

The label of a page is its navigation label. The label of a widget is its class name in words, in sentence case: `RevenueChart` reads "Revenue chart", and every capital starts a word, so `APIKeyWidget` reads "A p i key widget". Give it a `label` to change that.

## The static methods

Each argument of the attribute has a matching static method: `getPermissionAdd()`, `getPermissionOnly()`, `getPermissionExcept()`, `getPermissionGroup()`, `getPermissionLabel()`, `getPermissionDescription()`, `getPermissionKey()` and `getPermissionKeys()`. Each is public and static and takes no argument.

```php
public static function getPermissionLabel(): ?string
{
    return __('reports.sales');
}
```

A method wins over the attribute, field by field. A method that returns `null` takes that field away. Having one of the methods lists a page or a widget, as the attribute does.

## Classes you can't edit

A vendor's class takes the same fields under `overrides` in `config/fin-protector.php`, by class name:

```php
'overrides' => [
    Vendor\Package\Resources\MediaResource::class => ['group' => 'Content', 'except' => ['deleteAny']],
    Vendor\Package\Pages\AuditLog::class => ['keys' => ['view' => 'view-audit-log']],
    Vendor\Package\Widgets\StatsOverview::class => [],
],
```

An entry acts on what the class itself ended up with. Its text fields replace the class's. For a page or a widget the entry is also what lists it: `Some\Page::class => []` gives it one box, `view`.

## Custom permissions

A permission that belongs to no resource, page or widget. Its key is stored exactly as written.

In the config:

```php
'custom' => [
    'impersonate-users' => ['label' => 'Impersonate users', 'group' => 'Administration'],
],
```

From a plugin, through an instance method found by name:

```php
public function getCustomPermissions(): array
{
    return [
        'export-reports' => ['label' => 'Export reports', 'description' => 'Download any report as CSV'],
    ];
}
```

Each entry takes `label`, `group` and `description`, all optional. A permission with no label shows its key in words. A key from the config alone sits under the editor's last tab, General. A plugin's key sits on the panels that carry the plugin. A custom key of the config belongs to no panel, and gets a row on every panel's guard. A config entry with the same key as a plugin's replaces that plugin's label, group or description. `exclude` drops a custom permission by its key.

## Leaving things out

`exclude` lists class names and custom keys, each exactly as registered. No patterns. An excluded class gets no row, and what it declares does not count towards its model's abilities:

```php
'exclude' => [
    App\Filament\Resources\Drafts\DraftResource::class,
    'acme.export',
],
```

A page or a widget that only an excluded resource shows is left out with it. An `exclude` entry for one of them is fine. An `overrides` entry for one of them lists nothing, and is reported as matching nothing.

`exclude_panels` lists panel ids. Nothing on a listed panel is read, so it gets no rows:

```php
'exclude_panels' => ['customer'],
```

A role keeps what it holds from a left-out panel. The editor names those permissions in its line about unlisted permissions, and a save leaves them alone. More in [Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#exclude_panels).

## Mistakes are findings

A mistake in a declaration or in the config never throws. It is recorded as a finding, and only the field or the entry it is in is lost. The mistakes: a value of the wrong type, an argument the package does not know, an ability `only` or `except` names that the class does not have, a key made only of digits, an ability, key or name made only of blanks, a class that does not load, a config entry that matches nothing. With `app.debug` on, the role editor shows the findings in a box above the tree. `php artisan fin-protector:check` lists them on the console, each with what settles it ([Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#warnings)). In code, `FinProtector::findings()` lists them ([The registry](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md#findings)).

## Writing the checks

A resource's abilities are decided by its model's policy. Check the key the editor offers:

```php
class PostPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('post.viewAny');
    }

    public function publish(User $user, Post $post): bool
    {
        return $user->can('post.publish');
    }
}
```

Spatie answers `can()` with the permission of that name. A page checks in `canAccess()`, a widget in `canView()`:

```php
public static function canAccess(): bool
{
    return auth()->user()?->can('settings.view') ?? false;
}
```

The editor reads each policy. A method that holds its ability's key as a string covers the ability. Where a method does not, the row carries the "Custom policy" mark; where the model has no policy, the "No policy" mark ([The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#policy-marks)). A policy that builds its keys in a helper therefore reads as custom on every row.

On a panel without strict authorization, a resource whose model has no policy is open to every user of the panel, and so is an ability its policy has no method for. Filament decides that, not Protector.
