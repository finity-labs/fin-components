# Declaring permissions

How a resource, a page, a widget or a plugin tells Protector which permissions it has: the `#[Permissions]` attribute, the static methods, the config's `overrides` and `custom`, and what to leave out. In 0.1.0 a listed permission does nothing until your own code checks it; the last section shows how. From 0.2.0 [the `RequiresPermission` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget) does it for a page or a widget.

## What gets a row

The registry reads every panel. A row in the role editor stands for one class, on each panel that has it:

- **Every resource** gets a row, with nothing declared. Its abilities start from `default_abilities` (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`). A model that uses `SoftDeletes` adds `restore`, `restoreAny`, `forceDelete` and `forceDeleteAny`.
- **A page or a widget** gets a row only when it asks: it carries `#[Permissions]` (a bare one is enough), it has one of the static methods below, or the config names it under `overrides`. From 0.2.0 [the `RequiresPermission` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget) is one more way to ask. Its one ability is `view`. A `canAccess()` or `canView()` on the class does not list it.
- **A resource's own pages** (its list, create, edit and view pages) never get a row. The resource's abilities cover them.
- **Widgets** are read from the panel and from each resource's `getWidgets()`. From 0.2.0 they are read from the pages too. A panel's widget sits in the editor under "Dashboard". A widget only a page or a resource shows [has its box in that row](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-widget-on-a-page-or-a-resource). In 0.1.x a resource's widget has a row of its own in the resource's group.
- **Custom permissions**, which belong to no class, come from the config and from plugins ([below](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#custom-permissions)).

A model reached only through a relation manager has no resource, so it has no row. Use a custom permission for it.

Two resources on one model offer the same keys. Each gets a row, the two rows share their permissions, and ticking a box on one ticks it on the other. Leave one of them out with `exclude` if you want one row.

## Being listed enforces nothing

In 0.1.0 a box in the editor gives or takes away a Spatie permission row, and that is all. Nothing in the package checks it. What decides is your own code: the model's policy for a resource, `canAccess()` on a page, `canView()` on a widget. See [Writing the checks](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#writing-the-checks).

From 0.2.0 this holds for a class without the `RequiresPermission` trait. With it a page or a widget [is closed](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget) to whoever lacks its key. `php artisan fin-protector:check` then names each listed page and widget nothing checks, and the editor [marks its row](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#policy-marks).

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
| `group` | string | The group the row sits in, in place of its navigation group. A widget whose box is in the row of a page or a resource stays there. |
| `label` | string | The row's label, in place of the one Filament gives the class. |
| `description` | string | A line under the row's label. For a widget in the row of a page or a resource, a line under its box. |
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

The box decides nothing until the page asks for its key: in a [`canAccess()` of your own](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#writing-the-checks), or from 0.2.0 with the trait of the next section.

The label of a page is its navigation label. The label of a widget is its class name in words, in sentence case: `RevenueChart` reads "Revenue chart", and every capital starts a word, so `APIKeyWidget` reads "A p i key widget". Give it a `label` to change that.

### A widget on a page or a resource

From 0.2.0 a page is asked for its widgets: `getHeaderWidgets()`, `getFooterWidgets()`, and `getWidgets()` on a dashboard of your own. A resource is asked for its `getWidgets()`, as before, and so are its own pages. A widget that asks for a permission and that only pages and resources show has no row in the role editor, unless none of those has a permission of its own. Its box stands in the row of the page or the resource, under the boxes of that row, with the widget's name. With more than one permission each box says its own:

```
Sales report     [ ] View   [ ] Export
                 [ ] Totals
                 [ ] Top customers: View
                 [ ] Top customers: Refresh
```

- **The key is the widget's own,** here `totals.view`. On two pages, or on a page and a resource, it is one box, drawn in each of their rows.
- **Where the page has the trait too, a role needs both:** the page's View to open the page, and the widget's box to see the widget on it.
- **A widget the panel lists** keeps its row under "Dashboard", because the default dashboard draws it too.
- **Where the page has no permission,** or an empty `only` left the resource none, the widget has a row of its own, in the group of that page or resource.
- **Nobody has opened the page when it is asked.** It has no record, and in a command there is no user. Where a list can't be read without one, `php artisan fin-protector:check` says so (`class-failed`), and the widgets on that list get no box from it. Where only a user is missing, they have a box in the role editor all the same, and `generate --rows` makes no row for them. A widget named under a condition has a box while the condition holds. So name the widgets in every case, and let each widget's `canView()` decide.
- **Keep queries and messages out of these lists.** They run each time Protector reads the permissions, for the role editor and in its commands among others, and for a page under `exclude` too. `fin-protector:check` asks the pages of a panel under `exclude_panels` as well.

## Closing a page or a widget

From 0.2.0 the `RequiresPermission` trait closes a page or a widget to everyone who doesn't hold its `view` key:

```php
use FinityLabs\FinProtector\Concerns\RequiresPermission;

class SalesReport extends Page
{
    use RequiresPermission;

    // ...
}
```

A page answers 403, on the first request and on every later one, and its menu entry is gone. A widget isn't drawn. The key is the one the box in the editor saves, here `sales-report.view`. A [super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md) gets in. Somebody who isn't signed in doesn't. The trait also lists the class, so it needs no attribute. Where there is one, its fields count as before.

### A page people use today

Close it in this order:

1. List the page with `#[Permissions]` and deploy, with `php artisan fin-protector:generate --rows` after `migrate`. Everybody still gets in. Until step 3 the editor marks the row "Not enforced", and `php artisan fin-protector:check` warns:

   ```text
   Warning App\Filament\Pages\SalesReport  nothing checks sales-report.view, so it is open to every panel user: add the RequiresPermission trait
   ```

2. Tick the box for each role that needs the page. `php artisan fin-protector:check -v` names a key no role holds:

   ```text
   Note sales-report.view [web] .................................................. no role holds it
   ```

3. Add the trait and deploy. Now the page is closed.

The other way round, everybody but a super admin is locked out on the first request.

### A rule of your own beside it

A `canAccess()` or `canView()` of your own stands in the trait's place. Call `static::hasPermission()` in it:

```php
class SalesReport extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return static::hasPermission()
            && auth()->user()->is_active;
    }
}
```

A widget does the same in `canView()`. Forget the call and the box decides nothing. `check` names such a class (`trait-not-called`), and the editor marks its row.

`check` finds the call and not what you make of the answer. `static::hasPermission() || true` and a `!` in front of it go unnoticed, and so does a call that asks for another ability through a variable.

In a class that others extend, write `static::` and not the class's name. By its name it asks for its own key, also where a child is opened.

With no method of your own, a rule in the parent class still counts: the permission and the parent's `canAccess()` or `canView()` both have to say yes. `hasPermission()` is the permission alone.

### Abilities you add

The trait checks `view` alone. The page's own code checks the others:

```php
#[Permissions(add: ['export' => 'Export'])]
class SalesReport extends Page
{
    use RequiresPermission;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->visible(fn () => static::hasPermission('export')),
        ];
    }
}
```

`permissionKey('export')` gives the key itself, for Filament's `authorize()`, a route or a test:

```php
Route::get('/reports/export', ExportReport::class)
    ->can(SalesReport::permissionKey('export'));
```

With no argument both mean `view`. The browser can call neither. A name the class doesn't have is an exception the first time the line runs:

```text
App\Filament\Pages\SalesReport has no ability [exprot]. It has: view, export.
```

### What it doesn't close

- **The pages in a cluster.** On a cluster the trait closes the cluster's own address and its menu entry, and none of the pages inside. Put it on each of them. `check` names an open one (`open-in-cluster`).
- **What runs before the answer.** The page's own `boot()` and `mount()` run before the 403, as on every page of Filament. Change no data there.
- **A page without Filament's own check.** Filament asks in two methods every page inherits, `mountCanAuthorizeAccess()` and `hydrateCanAuthorizeAccess()`, and of a widget in `bootCanAuthorizeAccess()`. Don't write these yourself: a page with empty ones of its own opens for every panel user, and `check` doesn't say so.
- **A rule of your app's own Gate.** A `Gate::before` or a `Gate::after` that says yes, or a `Gate::define()` of the key's name that does, lets in a user who lacks the key.

### Where to leave it off

- **The dashboard.** Filament leads there after the login, so a user without its key gets the 403 first. Where the dashboard has an address of its own and the user may open no page of the panel at all, the browser goes round in a circle. Leave the dashboard open and close its widgets.
- **A login or a registration page.** The trait closes it to everyone. So does a widget with the trait that stands in its schema: nobody is signed in there, so no key helps.
- **A resource and its own pages.** There is no box for the trait there, so only a super admin gets in, and `check` says so (`misplaced-trait`). Add the ability on the resource and check it in the policy. On a relation manager and on a `ManageRelatedRecords` page PHP stops with a fatal error.

### Small print

- **A widget you name in a Blade view of your own,** or put in a page's schema with `Livewire::make()`, gets no box from that. Where nothing else lists it, put its key under [`custom`](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#custom). It answers 403 for the whole page where the key is missing. Ask first, in a schema with `->visible(fn (): bool => Revenue::canView())`, in a view so:

  ```blade
  @if (\App\Filament\Widgets\Revenue::canView())
      @livewire(\App\Filament\Widgets\Revenue::class)
  @endif
  ```

- **A class whose parent has the trait** and that writes a method of its own repeats the parent's parameters: `canAccess(array $parameters = [])` on a page, `canView(mixed ...$parameters)` on a widget. With `canAccess(): bool` or `canView(): bool` PHP stops with a fatal error there. In the class that has the trait itself the short form is right.
- **A profile page and a tenant's pages** get no row by themselves, and are not asked for their widgets. List the key of the page, and of a widget only it shows, under [`custom`](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#custom).
- **`permissionKey()` is for a request.** In a provider's `register()` it asks Filament for its panels before they are there, and the app is left without them.
- **A cached route file** keeps the key it was made with. Run `php artisan route:cache` again after a key changes.
- **Two panels on two guards can share one user model.** A role then counts on the panel of the guard it was made for.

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

A page or a widget that only an excluded resource shows is left out with it, and so is a widget that only an excluded page shows. An `exclude` entry for one of them is fine. An `overrides` entry for one of them lists nothing, and is reported as matching nothing.

`exclude_panels` lists panel ids. Nothing on a listed panel is read, so it gets no rows. From 0.2.0 the panel keeps its own access permission ([A left-out panel](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#a-left-out-panel)):

```php
'exclude_panels' => ['customer'],
```

A role keeps what it holds from a left-out panel. The editor names those permissions in its line about unlisted permissions, and a save leaves them alone. More in [Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#exclude_panels).

Both settings decide what the editor shows and take nothing away. So from 0.2.0 a page or a widget you leave out that has the `RequiresPermission` trait stays closed, and a role that already holds its key still gets in. Where its key is also another page's, widget's or resource's, a role with that box gets in too, and `php artisan fin-protector:check` names both.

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

Spatie answers `can()` with the permission of that name. A page checks in `canAccess()`, a widget in `canView()`. From 0.2.0 [the trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget) does it for you. Written out:

```php
public static function canAccess(): bool
{
    return auth()->user()?->can('settings.view') ?? false;
}
```

The editor reads each policy. A method that holds its ability's key as a string covers the ability. Where a method does not, the row carries the "Custom policy" mark; where the model has no policy, the "No policy" mark ([The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#policy-marks)). A policy that builds its keys in a helper therefore reads as custom on every row.

On a panel without strict authorization, a resource whose model has no policy is open to every user of the panel, and so is an ability its policy has no method for. Filament decides that, not Protector.
