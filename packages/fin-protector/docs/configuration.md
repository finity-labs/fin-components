# Configuration

Every key of `config/fin-protector.php`: the abilities every resource starts with, what to leave out, custom permissions, overrides for classes you can't edit, how keys are built, ability labels, your own resolvers, the editor's layout and spacing, the super admin role, and the findings `fin-protector:check` accepts.

## Publishing

```bash
php artisan vendor:publish --tag=fin-protector-config
```

Laravel merges the package's file under yours by top-level key. A key your file leaves out takes the package's value. A key your file has replaces the package's key entirely: a `keys` block with only `format` in it has no `case` or `ability_case`, and those two take their defaults, `kebab` and `null`.

Class names may be written in full or imported with `use`. Pint's Laravel preset turns full names into imports; both read the same.

A mistake in the file never throws. It is a finding, shown with `app.debug` on in the role editor, in a box above the tree. `php artisan fin-protector:check` lists it on the console ([Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#warnings)), and `FinProtector::findings()` in code ([The registry](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md#findings)). The setting it concerns is read as if it were left out.

## default_abilities

```php
'default_abilities' => ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'],
```

The abilities every resource starts with. `restore`, `restoreAny`, `forceDelete` and `forceDeleteAny` are added for a model that uses `SoftDeletes`. Anything else, including `replicate` and `reorder`, is added on the resource or under `overrides`. A list in your file replaces this one entirely. The Roles screen's own row ignores it and always has its six boxes.

## exclude

```php
'exclude' => [
    App\Filament\Resources\Drafts\DraftResource::class,
    'acme.export',
],
```

Class names and custom permission keys, each exactly as registered. No patterns. An excluded class gets no row, and what it declares does not count towards its model's abilities. An entry that matches nothing is a finding. See [Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#leaving-things-out).

## exclude_panels

```php
'exclude_panels' => ['customer'],
```

Panel ids to leave out whole. Nothing on a listed panel is read, so it gets no rows and no findings.

- A role keeps what it holds from that panel. The role editor names those permissions in its line about unlisted permissions, and a save leaves them alone.
- An id that names no panel is a finding. A value that is not a list, or an entry that is not an id, is an `InvalidValue` finding.
- An `exclude` or `overrides` entry for a class that only that panel has now matches nothing, and is reported.
- Listing every panel that carries the Roles screen closes the screen under the shipped policy, because the screen's own keys are no longer built.
- A listed panel's guard is still offered in the role form's guard select.
- A discovery class of your own that does not wrap the package's does not get the list.
- From 0.2.0 a page or a widget there that has the `RequiresPermission` trait stays closed, and `php artisan fin-protector:check` says where its key has no box.
- From 0.2.0 the panel itself keeps its access permission, and the editor has no box for it, unless the key is also a `custom` entry's or another panel's. Set `'access' => false` under `panels` for a panel that should be open, or `->accessPermission(false)` where the plugin names the key.

## panels

```php
'panels' => [
    'admin' => ['access' => 'ViewAdminPanel'],
    'customer' => ['access' => false],
],
```

From 0.2.0. Settings for one panel, by panel id. Every panel has a permission that opens it, with a key built from `keys`. It decides nothing until your user model asks for it ([Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md)).

- `access` names another key for it, stored exactly as written. `false` leaves the panel without one. With the package's trait on the user model, everyone who signs in on its guard gets in. With a `canAccessPanel()` of your own, that method decides.
- The plugin's `->accessPermission()` on a panel wins over the entry here, also over a `false`.
- An id that names no panel is a finding. So is a field other than `access`, and a value that is neither text nor `false`: the built key stays in force then.
- A text that is empty or only digits can have no row. Once your user model asks for it, the panel is closed to everyone but a super admin. `check` says so.

## custom

```php
'custom' => [
    'impersonate-users' => ['label' => 'Impersonate users', 'group' => 'Administration'],
],
```

Permissions that belong to no resource, page or widget, by key. The key is stored exactly as written. Each entry takes `label`, `group` and `description`. An entry with the same key as one a plugin declares replaces that plugin's label, group or description. A key from the config alone sits under the editor's last tab, General. A permission row nothing declares is declared by listing its key here, which ends the note `fin-protector:check` has for it. See [Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#custom-permissions).

## overrides

```php
'overrides' => [
    Vendor\Package\Resources\MediaResource::class => ['group' => 'Content', 'except' => ['deleteAny']],
    Vendor\Package\Pages\AuditLog::class => ['keys' => ['view' => 'view-audit-log']],
],
```

Changes for a class you can't edit, by class name. An entry takes the attribute's fields: `add`, `only`, `except`, `group`, `label`, `description`, `key` and `keys`. Its `only`, `except` and `add` act on what the class ended up with. For a page or a widget, the entry is also what lists it, even an empty one. To offer exactly the abilities a resource has rows for, give `only` and `add` together: with `add` alone the editor also offers the default abilities, whose boxes have no row and show unticked.

## keys

```php
'keys' => [
    'format' => '{folders}.{model}.{ability}',
    'case' => 'kebab',
    'ability_case' => null,
],
```

How a key is built.

**`format`** is the template:

- `{folders}`: the folders below `Models` for a resource's model, or below `Pages` or `Widgets` for a page or a widget. A class in no such folder takes the folders below its namespace root: `App\Domain\Billing\Invoice` gives `domain.billing.invoice.viewAny`. For a class the app does not own, the package's Composer name without its vendor comes first.
- `{model}`: the model's class name, or the page's or widget's.
- `{ability}`: the ability.

Folders are joined with the text that follows `{folders}` in the format, or with the text before it when the format ends with `{folders}`. A part that comes out empty takes its separator with it.

**`case`** changes folders and names only: `kebab`, `snake`, `camel` or `pascal`. **`ability_case`** changes the ability only, with the same four. Left at `null`, or left out, the ability stays as Laravel writes it, `viewAny`.

With the shipped settings:

| Class | Key |
|---|---|
| a resource on `App\Models\Post` | `post.viewAny` |
| a resource on `App\Models\Shop\OrderItem` | `shop.order-item.viewAny` |
| the page `App\Filament\Pages\Reports\SalesReport` | `reports.sales-report.view` |
| a resource on Spatie's `Spatie\Permission\Models\Role` | `laravel-permission.role.viewAny` |

With `'format' => '{ability}:{model}'` and `pascal` for both cases, the same four classes give `ViewAny:Post`, `ViewAny:OrderItem`, `View:SalesReport` and `ViewAny:Role`.

What the settings never change:

- An exact key (`keys:` on a class or under `overrides`) and a custom permission's key are stored as written.
- A pinned base (`key:`) stays as written, and the ability next to it takes its case: `key: 'role'` with the pascal settings above gives `ViewAny:role`.

An ability is cased by its words, and every capital starts a word. So `exportPDF` in kebab is `export-p-d-f`, and `VIEW` is `v-i-e-w`. A dot or a colon is no word break: `reports.export` in pascal is `Reports.export`, `export:pdf` is `Export:pdf`. An ability with no word in it keeps its text. Give an ability that comes out wrong an exact key with `keys`.

What the settings can't produce, and your own key builder can ([resolvers](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#resolvers)): a dot moved or dropped, `FAQ` kept in capitals, upper snake case, a key that follows the resource class and not its model, a word other than `view` for a page or a widget. Your own key builder replaces `format` and both case settings, and is handed the ability as written.

A value that is none of the four cases, or a name under `keys` the package does not read, is a finding, and the setting is read as left out. Behind a key builder of your own neither is reported.

**Changing a setting on an app that has rows** renames every built key. The rows under the old names are kept: they show in the editor's line about unlisted permissions, and a policy that names the old keys reads as custom.

Under `ability_case`, two spellings of one ability on one class (`send_test`, `sendTest`) become one key, so one permission.

## ability_labels

```php
'ability_labels' => [
    'viewAny' => 'Browse',
    'publish' => 'permissions.publish',
],
```

Your own word for an ability, by ability, as plain text or a translation key. It replaces Filament's word for one of Filament's twelve abilities, as a box's label and as the column head in the matrix. It also names an ability you add wherever it is added without a label. A label given with `add` wins over it. An entry that is not ability => text is a finding.

## resolvers

```php
'resolvers' => [
    'discovery' => null, // FinityLabs\FinProtector\Contracts\DiscoversPermissions
    'keys' => null,      // FinityLabs\FinProtector\Contracts\BuildsPermissionKeys
    'groups' => null,    // FinityLabs\FinProtector\Contracts\ResolvesGroups
    'labels' => null,    // FinityLabs\FinProtector\Contracts\ResolvesLabels
],
```

Your own class for one of the four steps, or `null` for the package's own. Your class implements the contract. It is made through the container, so it can take the package's own class as a constructor argument and hand it what it does not change:

| Step | Contract | The package's class |
|---|---|---|
| `discovery` | `DiscoversPermissions::discover(): DiscoveryResult` | `FinityLabs\FinProtector\Registry\PanelDiscovery` |
| `keys` | `BuildsPermissionKeys::key(Entity $entity, string $ability): string` | `FinityLabs\FinProtector\Registry\KeyBuilder` |
| `groups` | `ResolvesGroups::group(Entity $entity): ?string` | `FinityLabs\FinProtector\Registry\GroupResolver` |
| `labels` | `ResolvesLabels`, five methods, below | `FinityLabs\FinProtector\Registry\LabelResolver` |

A class that does not exist, does not fit its contract or cannot be made is a `ResolverFailed` finding, and the package's own is used. So is a discovery class that throws. When one of the other three throws, only that answer is lost, and a `ClassFailed` finding names the method: a key that throws leaves that ability out, so no box is drawn for it (a key that comes back empty draws a box nobody can tick); a label that throws reads as the class name in words; a group that throws leaves the row with no group; a column head that throws reads as the package's word.

From 0.2.0 two things hold for a page or a widget with the [`RequiresPermission` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget), which builds its key from the class and the config alone:

- **A key your discovery class changes** has to be pinned, with `keys` on the attribute or under `overrides`. The trait doesn't ask the discovery class, so without the pin the page stays closed to a role that holds the changed key alone.
- **A key builder** must not read the entity's `registeredPlainly`, `configurationKeys`, `resources` or `pages` for a page or a widget. The trait does not know how a class is registered.

Where the trait's key and the editor's differ, `php artisan fin-protector:check` says `no-box` and names both.

**`ResolvesLabels`** has five methods:

- `label(Entity $entity): string`, a row's label;
- `description(Entity $entity): ?string`, the line under it;
- `abilityLabel(Entity $entity, string $ability): string`, a box's label on one row;
- `customLabel(CustomPermission $permission): string`, a custom permission's label;
- `standardAbilityLabel(string $ability): string`, the word for one of Filament's twelve abilities, heading its column in the matrix. It takes no entity: one word for every row.

A label resolver that changes one thing and hands the rest to the package's:

```php
use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\LabelResolver;

final class AppLabels implements ResolvesLabels
{
    public function __construct(private readonly LabelResolver $default) {}

    public function label(Entity $entity): string
    {
        return $this->default->label($entity);
    }

    public function description(Entity $entity): ?string
    {
        return $this->default->description($entity);
    }

    public function abilityLabel(Entity $entity, string $ability): string
    {
        return $ability === 'viewAny' ? 'Browse' : $this->default->abilityLabel($entity, $ability);
    }

    public function customLabel(CustomPermission $permission): string
    {
        return $this->default->customLabel($permission);
    }

    public function standardAbilityLabel(string $ability): string
    {
        return $ability === 'viewAny' ? 'Browse' : $this->default->standardAbilityLabel($ability);
    }
}
```

Your own discovery class takes the package's result and changes it. `Entity::with()` and `DiscoveryResult::with()` give changed copies:

```php
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Registry\PanelDiscovery;

final class AppDiscovery implements DiscoversPermissions
{
    public function __construct(private readonly PanelDiscovery $default) {}

    public function discover(): DiscoveryResult
    {
        $result = $this->default->discover();
        $entities = [];

        foreach ($result->entities as $entity) {
            if ($entity->class === PostResource::class) {
                $entity = $entity->with(keys: [...$entity->keys, 'viewAny' => 'posts.browse']);
            }

            $entities[] = $entity;
        }

        return $result->with(entities: $entities);
    }
}
```

## editor

```php
'editor' => [
    'layout' => 'matrix',
    'compact' => false,
],
```

How the role editor draws the permissions. Pictures of each layout and spacing are in [The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#layouts).

- **`layout`**: `'matrix'` (the default), `'list'` or `'cards'`, or a `FinityLabs\FinProtector\Enums\TreeLayout` case (`TreeLayout::List`). The word is case-sensitive: `'CARDS'` is reported.
- **`compact`**: `true` for the tighter spacing, or `false` for Filament's own; only the spacing changes. No other value is taken: `'1'`, `1`, `'yes'` and `'false'` are reported and read as not compact. `env('PROTECTOR_COMPACT', false)` works, because `env()` turns `"true"` and `"false"` into booleans; an env value of `1` is the string `'1'`, and is reported.

A value either setting does not know is a finding, shown with debug on in the editor, and the matrix or Filament's spacing is drawn. A name under `editor` other than the two is a finding too, and so is an `editor` that is not an array. A file with no `editor` block gets the matrix and Filament's spacing, with no finding.

On a panel that carries the plugin, its `->editorLayout()` and `->compactEditor()` win over these two ([The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#per-panel)).

## super_admin

```php
'super_admin' => [
    'role' => null,
],
```

From 0.2.0. The name of one role whose holders pass every check that goes through Laravel's Gate. `null`, the default, names none, and nobody is a super admin. Look at who holds the role before you name it. [The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md) says what it passes, what it doesn't, and how to give the role to a user.

A `role` that is neither text nor `null`, and a `super_admin` that is no array, name nobody and are an `InvalidValue` finding. A name under `super_admin` other than `role` is an `UnknownArgument` finding. A file with no `super_admin` block names nobody, with no finding.

## check

```php
'check' => [
    'accept' => [
        // 'no-policy' => [App\Models\Draft::class], // only the import writes these
        // 'no-method' => ['media.replicate'],
    ],
],
```

The findings of `php artisan fin-protector:check` you have looked at and want as they are, by type and subject. A PHP comment beside an entry is the place for the reason:

```php
'check' => [
    'accept' => [
        // Only the import writes these.
        'no-policy' => [App\Models\Draft::class],
        'no-method' => ['media.replicate'],
    ],
],
```

An accepted finding no longer fails the command. It is counted, and listed under `-v`. What the subject is for each type stands in the tables of [Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#what-it-finds): the model, the key, or what the line prints after the level. The five about a page's or a widget's check go by the class: `not-enforced`, `trait-not-called`, `misplaced-trait`, `no-box` and `open-in-cluster`.

An entry that names nothing found is a warning of `check`, and so is a type that does not exist, a note's type, a value that is no list, a subject that is no text and a key of the block that is not `accept`. None of them throws. Only `check` acts on the list. `fin-protector:generate` reads it for the line about what is still open, and writes a policy for an accepted model all the same.

A file with no `check` block accepts nothing, with no finding.

## After a change

- Where the config is cached, run `php artisan config:cache` again. A key the package added in an update is read as missing until then.
- Reload every role page that was open before the change, before you save it. If the editor starts to offer keys the role already holds while a role page is open, that page saves them as unticked: the save is accepted, and the role loses those keys. A save from a page opened before keys were taken away is refused, with a message that names the keys that are gone.
