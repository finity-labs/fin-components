# The Roles screen

The resource the plugin puts on a panel: the list, the role form, Replicate and Delete, the plugin's options, a class of your own, teams and tenancy, and the role select for a user form. Who may open it is in [Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen).

## The list

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/roles-list.png" alt="The Roles list: each role's share of the permissions, its users, and icon buttons for View, Edit, Replicate and Delete" width="880">

Every role the screen's query finds, with these columns:

- **Name**, as stored: a role is named by this text in code and in the database. Searchable and sortable.
- **Guard**, shown while the listed roles are on more than one guard.
- **Permissions**: the role's share of what the editor offers on its guard, "held / total", with a bar in the panel's primary color. It counts what the role's View page counts: rows on the role's own guard whose names the editor offers. A row of another guard, and a name the editor does not offer, are not counted. A role on a guard no panel uses reads its share of the config's custom permissions, or `0 / 0` when there are none. Sorting by the column sorts by the held number.
- **Users**: how many models hold the role, counted on Spatie's pivot table, so every model of every guard counts.
- **Updated at**: hidden until switched on. It moves when the role's permissions change.

Each row has View, Edit, Replicate and Delete as icon buttons, with the action's name as a tooltip. There is no bulk action. The View and Edit pages keep their header buttons: Edit and Replicate on View, and View, Replicate and Delete on Edit.

**The super admin role, from 0.2.0.** While the config names one, its row reads "Every permission" in place of the figures and has View and Replicate only. Sorting by Permissions still goes by the rows it holds. The rest is in [The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md#the-role-on-the-roles-screen).

## Creating and editing a role

The form holds the name, the guard and the [role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md).

- The name is required, 255 characters at most, and unique per guard over the role model's whole table, the role itself left out. In a list you narrowed, the message can name a role the admin cannot see.
- From 0.2.0, the super admin role's name is refused to everyone but a super admin, here and in the Replicate dialog.
- A new role gets the guard of the panel it is created in.
- Where the app's panels use more than one auth guard, the Create page shows a guard select: every panel's guard, in the order the panels are registered, preset to this panel's. Choosing another guard drops the ticks for keys the editor does not offer on that guard. A guard that is no panel's is refused.
- A role's guard can't be changed after it is created. The Edit page shows the guard and says so.
- With one guard among the panels, the form checks the name and draws the editor on the panel's guard, whatever a request sends.

## Guards

The list shows roles of every guard the screen's query finds, so one panel can manage the roles of another panel's guard. The editor always draws the role's own guard:

- A permission row of another guard that a role holds is kept, never changed by the editor, and named as `name (guard)` in the line about unlisted permissions.
- A custom permission that a class on another guard's panel also builds gets a box of its own under General when no row on this guard shows it.
- The notice about permissions claimed more than once shows what concerns the role's guard.

## Replicate

Filament's Replicate action copies a role, with a dialog for the new name, checked on the source's guard. The copy gets every permission row the source holds, whatever its name or guard, including the rows the editor does not list. The copy fires no Spatie event. From 0.2.0, a copy of the super admin role under another name gets its rows and makes nobody a super admin. Then the page goes to the copy's Edit page, or to the list if you may not edit it.

Replicate asks for the `replicate` ability and nothing else. The shipped policy checks the Roles screen's `replicate` key. Your own policy on the role model needs a `replicate` method, or Replicate is refused to everyone.

## Delete

Delete asks for confirmation and says how many users hold the role and lose it, or that nobody holds it. It runs in one transaction, rolled back when anything refuses the deletion. From 0.2.0, the super admin role can't be deleted here while the config names it.

A role on a guard with no user model, or whose provider names a user class that is gone, can be deleted from the screen too: the role goes with every row that points at it, and no model event fires. Spatie's own `$role->delete()` throws on such a role, after it has taken the role's permissions off.

## Plugin options

All per panel, on the plugin's line:

```php
use FinityLabs\FinProtector\FinProtectorPlugin;

FinProtectorPlugin::make()
    ->registerRolePolicy()
    ->navigationGroup('Settings')
    ->navigationSort(200)
    ->slug('access/roles');
```

| Option | Default | Closure |
|---|---|---|
| `navigationLabel()` | "Roles" | yes |
| `navigationIcon()` | none | yes |
| `navigationGroup()` | none | yes |
| `navigationSort()` | none | yes |
| `modelLabel()` | "role" | yes |
| `pluralModelLabel()` | "roles" | yes |
| `cluster()` | none | no |
| `slug()` | `roles` | no |

The labels come in the package's 59 languages unless you set them. `cluster()` and `slug()` take no closure: the routes of every panel are registered in one go, before there is a request to evaluate a closure for. A slug may hold a slash. An empty slug throws an `InvalidArgumentException` where `slug()` is called: the list would sit at the panel's root.

The other options are `registerRolePolicy()` ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen)), `roleResource()` (below), `editorLayout()` and `compactEditor()` ([The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#per-panel)).

## A class of your own

To change the screen beyond the options, extend the package's resource and name your class on the plugin:

```php
use FinityLabs\FinProtector\Resources\Roles\RoleResource as BaseRoleResource;
use Illuminate\Database\Eloquent\Builder;

class RoleResource extends BaseRoleResource
{
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('name', '!=', 'importer');
    }
}
```

```php
FinProtectorPlugin::make()->roleResource(\App\Filament\Resources\RoleResource::class)
```

- `roleResource()` takes a class that extends `FinityLabs\FinProtector\Resources\Roles\RoleResource`. Anything else is not used: the package's own stays, and the registry reports the name as a finding.
- The four pages, the table, Replicate, Delete, the role select and the shipped policy use the class set on the panel.
- `getEloquentQuery()` is the one place to narrow which roles the screen lists and changes. The name's unique rule still looks at the role model's whole table.
- A `DeleteBulkAction` you add asks for `deleteAny` alone, so from 0.2.0 it would delete the super admin role with the rest. Give it `->authorizeIndividualRecords()` with no argument, which keeps the role. With `'delete'` in it the role goes too. A `RestoreBulkAction` needs the same, or it brings the role back.
- Where a Create or Edit page of your own overrides `handleRecordCreation()` or `handleRecordUpdate()`, call the parent. From 0.2.0 the check after the save stands there, which keeps the super admin role's name for super admins.
- Your class takes the Roles row's place in the editor, with the same six keys: the keys follow the role model, not the resource class.
- The Create and Edit pages, Replicate and Delete each write in one transaction on the role model's connection. With Spatie's tables on a connection other than the default, what your class writes on the default connection is outside that transaction.

## Teams and tenancy

With Spatie's `permission.teams` on, the screen lists and writes nothing, and says why. Its navigation item stays, the list opens empty with "Roles per team are not supported yet", creating answers 403 and viewing or editing 404, and nothing is written. The permissions field on a form of your own keeps working. The role select is disabled with the same reason.

An app that runs roles per team extends the resource, returns `false` from `refusesTeams()`, narrows `getEloquentQuery()` to its team, and gives a new role its team itself: the Create page saves the model, and Spatie sets a role's team only in its own `create()`. The name check looks at every team.

On a panel with Filament's tenancy, roles belong to the app, not to a tenant. The resource is not scoped to the tenant.

## Assigning roles to users

`FinityLabs\FinProtector\Forms\Components\RolesSelect` is Filament's select, set up to assign roles in a user form of your own:

```php
use FinityLabs\FinProtector\Forms\Components\RolesSelect;

RolesSelect::make('roles'),
```

- It offers the roles the panel's Roles screen lists, on every guard the user's model signs in on, sorted by name, then guard. An option shows its guard after the name only when the offered roles are on more than one guard.
- A save gives and takes away only offered roles, in one transaction. A role the user holds that was not offered stays.
- On an edit page the roles are written before the user's own fields: unless the page opens a transaction, a save that fails on those fields leaves the roles changed.
- It is disabled while Spatie's teams are on.
- **It asks no policy.** Whoever may change the field can give any role it offers. Say who may see or change it with Filament's `visible()` and `disabled()`.
- **One role is kept back, from 0.2.0:** the super admin role is offered to a super admin only. On anybody else's save it stays with whoever holds it, and a line under the field says that this user is a super admin. It guards the role and not the account ([What is not guarded](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md#what-is-not-guarded)).
