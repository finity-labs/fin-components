# The role editor

The permissions field on the role's Edit page: what it shows, the three layouts and two spacings, search, filters, counts, selecting many boxes at once, the marks, boxes nobody can tick, what a save writes, and the read-only View page.

## What it shows

The editor draws every permission the registry knows for the role's guard, as a tree of tabs, groups and rows.

- **Tabs.** A tab for each panel on that guard, in the order the panels are registered, and a last tab, General, for the custom permissions that belong to no panel. The editor opens on the tab of the panel you are on. Each tab's badge shows how many of its boxes are ticked, or, during a search or a filter, how many of them match.
- **Groups.** In a tab, the rows with no group come first, then the groups by label. A row sits in its class's navigation group, or under its cluster's label where it has none. A panel's widgets sit under "Dashboard". A group from the attribute or the config wins.
- **Packages.** A class from a package sits in its navigation group like the app's own. In a group the app's rows come first, then each package's rows together under a heading with a cube icon and the package's short Composer name. A group whose every row comes from one package shows the package's badge beside its name instead.
- **Rows.** A row is a resource, a page, a widget or a custom permission, with a checkbox in front of its name that ticks or clears the row. Labels the package makes from code names are in sentence case ("Revenue chart", "Mark as paid"). A label you wrote, Filament's labels and the panel's name stay as written. Two rows with the same label in one group each show their class name under the label.
- **Widgets on a page or a resource.** From 0.2.0 a widget only a page or a resource shows has no row, unless that one has no permission of its own. Its box stands in the row of the page or the resource, on a line of its own under the row's boxes, and reads the widget's name: "Totals". With more than one permission each box says its own: "Top customers: View", "Top customers: Refresh". The row's checkbox takes them along. More in [Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-widget-on-a-page-or-a-resource).

## Layouts

Three layouts, set by `editor.layout` in the config, or per panel by the plugin.

- **`matrix`**, the default: each group is a table with a column for each of Filament's abilities its resources have, an empty cell where a resource lacks one, and a resource's other abilities after the columns. A page or a widget with one box, and a custom permission, are drawn as a box in front of the name, below the table.
- **`list`**: each row's boxes in a line beside its name, wrapping onto the next line where they do not fit. Each of Filament's abilities keeps its place down a group, as wide as its widest label there, so the same ability lines up from row to row. A row's other abilities follow on the same line.
- **`cards`**: a card per resource, its boxes two to a line, and a small card for a page or a widget with one box and for a custom permission.

<details>
<summary><b>Matrix</b>, Edit and View</summary>
<br>

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-edit.png" alt="The role editor in the matrix layout: one column per ability and one row per resource, page or widget, in the panel's navigation groups, with a tab per panel" width="880">

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-view.png" alt="The same role on its read-only View page, with Filament's check and cross icons in place of the boxes" width="880">

</details>

<details>
<summary><b>List</b>, Edit and View</summary>
<br>

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-edit.png" alt="The list layout: each row's boxes in lines, every ability in the same place down a group" width="880">

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-view.png" alt="The list layout on the View page" width="880">

</details>

<details>
<summary><b>Cards</b>, Edit and View</summary>
<br>

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-edit.png" alt="The cards layout: one card per resource, page or widget, its boxes two to a line" width="880">

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-view.png" alt="The cards layout on the View page" width="880">

</details>

## Spacing

`editor.compact` set to `true` gives each layout a tighter spacing. It changes the spacing only. Left `false`, the editor takes Filament's own.

<details>
<summary><b>Matrix, compact</b>, Edit and View</summary>
<br>

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-edit-compact.png" alt="The matrix with editor.compact on: the same editor in tighter spacing" width="880">

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-view-compact.png" alt="The compact matrix on the View page" width="880">

</details>

<details>
<summary><b>List, compact</b>, Edit and View</summary>
<br>

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-edit-compact.png" alt="The list with editor.compact on" width="880">

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-view-compact.png" alt="The compact list on the View page" width="880">

</details>

<details>
<summary><b>Cards, compact</b>, Edit and View</summary>
<br>

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-edit-compact.png" alt="The cards with editor.compact on" width="880">

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-view-compact.png" alt="The compact cards on the View page" width="880">

</details>

The pictures are of an example app with about 400 permissions on two panels, in English, with debug off.

## Per panel

On a panel that carries the plugin, two options win over the config:

```php
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\FinProtectorPlugin;

FinProtectorPlugin::make()
    ->editorLayout(TreeLayout::List)
    ->compactEditor();
```

- `->editorLayout()` takes a `TreeLayout` case, its value (`'list'`), or a closure that returns either. A value that names no layout is a finding on its panel, shown with debug on, and the config decides. What a closure returns is not checked.
- `->compactEditor()` takes `true` (the default when called with nothing), `false`, `null` or a closure. `null`, or a closure that returns `null`, leaves the spacing to the config. Anything a closure returns other than `true` reads as not compact.

A panel without the plugin, or a plugin with neither option set, reads the config. So an app with two panels can show the matrix on one and the list on the other. The config's side is in [Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#editor).

## Search

The search box works like the one on a Filament table. It looks through a row's label, description, class name and keys, its package's name, the group and panel names, and the ability labels. A row whose own text matches shows all its boxes; otherwise only the matching boxes show. Groups with a match open, the others hide, and clearing the search puts every group back.

The search runs in the browser and sends no request. Enter in the box never saves the form. Escape empties it, as the browser does for a search field; in a modal of your own around the field the same key would also close the modal.

On the Create page, choosing another guard draws another tree: the search is emptied and the groups go back to how they start.

## Filters

Two filters sit beside the search:

- **Type**: Resource, Page, Widget, Custom permission. From 0.2.0 Widget also finds the row of a page or a resource for the widgets in it, and shows their boxes alone.
- **Package**: App, and each package the rows come from. A row's package is the package its class, or its plugin, comes from, not the start of its key. The Roles row is under `fin-protector` while its keys begin with `laravel-permission`. The config's custom permissions are under App, a plugin's under the plugin's package.

A filter's button reads "All", or shows a badge with how many of its choices are ticked. The search and the filters work together, and none of them sends a request. A tab with no match left is dimmed and stays where it is.

## Counts

The role, each tab and each group show how many of their boxes are ticked: "161 / 380". The figures read left to right in every language, including right-to-left ones. A screen reader reads it as a sentence, "161 of 380 selected". A search or a filter changes none of these counts, only the tabs' badges, and the figures keep their width as they change.

## Selecting many boxes

Filament's "Select all" link, which turns into "Deselect all", sits on each group, each tab and the whole role. The checkbox in front of a row ticks or clears that row. During a search or a filter they act only on the boxes shown. Nothing asks for confirmation, and nothing is saved until the form is.

## Opening and closing groups

Up to 500 boxes, every group starts open; above that, every group starts closed. "Open all" and "Close all" act on the open tab.

## Policy marks

A row says when its boxes are not the whole answer. A resource's row can say two things:

- **No policy**: the model has no policy, so the boxes decide nothing yet. They are kept, saved and counted, and start to decide the day the model gets a policy. On a panel with strict authorization the mark's tooltip adds that the resource answers with an error until the model has one.
- **Custom policy**: the policy has rules of its own, so a tick may not be the whole answer. A policy reads as custom when one of its methods does not hold the permission's key as a string. The package's own role policy, the one `registerRolePolicy()` puts in place, gets no mark for that.

Both are about the resource's own boxes, and not about the box of a widget in its row.

From 0.2.0 a page's or a widget's row can say one:

- **Not enforced**: "Nothing checks this permission, so this box decides nothing yet." Add the [`RequiresPermission` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget), or a check of your own that names the key. The mark is about the View box. Whether the page's code asks for an ability you added is not looked at. For a widget in the row of a page or a resource, the mark stands under the widget's box.

Everyone who opens the editor sees it, with debug on or off. A page that is [listed first and closed later](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-page-people-use-today) has it in between. A page or a widget with a rule of its own has none, and `php artisan fin-protector:check -v` names it. A finding you accept in the config keeps its mark, because the box still decides nothing.

From 0.2.0 the first row of a panel's tab is "Panel access", the permission that opens the panel ([Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md)). It has the same mark while the user model's `canAccessPanel()` does not ask for it. While a role has another box ticked on the tab and not this one, the tab says "This role can't open this panel." Until the user model asks for the permission, the line tells what will be so on the day it does. The line follows the boxes as you tick, with no request, and shows on the View page too.

A mark is reached with Tab, and its text opens as a Filament tooltip on focus or hover; Escape closes it. With `app.debug` on, a resource's row also lists the policy's class, the abilities with no policy method, the abilities whose method does not check the permission, and whether a `before()` method can answer first. With debug off none of that leaves the server.

## Shared rows

A permission offered on more than one panel, or by more than one class, is one permission. Its row carries a gray "Shared" badge. The badge's tooltip names the other panels, and the abilities when only some of the row's boxes are shared, or the other rows that share the permission. Ticking such a box ticks every box of that permission.

## Boxes nobody can tick

A box is drawn disabled when its key is one Spatie cannot take safely:

- the key contains a separator or a wildcard character Spatie reads (`|`, for example);
- the key is longer than the name column holds;
- no key was built for it;
- the key is made only of digits;
- two keys differ only in upper and lower case, on any database.

A role that holds such a key keeps it, and the box shows ticked. The reason shows as a line under the row: the box's label, then the reason, for example `View Not selectable: the key "123" is made only of digits.` The box is described by that line for screen readers. A custom permission, and in the matrix and the cards a page or a widget with one box, carry the reason beside the box.

## Notices

- **Permissions claimed more than once**: a collapsed box, with debug on or off, that says what a collision means for the boxes. Two sources that build the same key are one permission, and ticking one ticks the other. Keys that differ only in case can't be ticked. A key that is also an ability's name passes that ability's check on every model, whatever its policy says. With debug on it also says how to fix each. Only the collisions that concern the role's guard are shown.
- **Mistakes in permission declarations**: with `app.debug` on, the registry's findings ([The registry](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md#findings)).
- **Unlisted permissions**: a line under the editor counts what the role holds that the editor does not list, and opens to their names. A row of another guard is named as `name (guard)`. The line is read only.

## Saving

The field saves with the form, on the role's own guard.

- A tick gives the role the permission. Where the permission row does not exist yet, the save creates it with the role's guard. That happens only for a key the editor offered, never for an unticked one.
- Unticking a box takes the permission off the role. No permission row is ever deleted.
- What the editor does not list is left alone: rows it does not offer, rows of another guard, and rows of a panel left out with `exclude_panels`.
- The Create and Edit pages save in one transaction on the role model's connection, whatever the panel's setting, and reset Spatie's cache after a failed save. A role's `updated_at` moves when its permissions change.
- On a database that compares names without case, a tick whose row is stored in another spelling is refused with a message, and nothing is written.
- A save that holds a key the editor no longer offers is refused with a message that names up to ten such keys and counts the rest. This happens when a page was left open while the key settings changed. The other way round is not caught: if the editor starts to offer keys the role already holds while a role page is open, that page saves them as unticked, and the role loses them. Reload an open role page after a change to the config or the classes before saving it.
- A process that is already running keeps the permissions it loaded: Spatie holds the list in memory. After a role's permissions change, restart your queue workers (`php artisan queue:restart`), and reload Octane's workers unless Spatie's reset listener is on (`permission.register_octane_reset_listener`, off by default). Where your servers do not share one cache store, also reset Spatie's cache on each of them with `php artisan permission:cache-reset`. Creating rows with `php artisan fin-protector:generate --rows` needs none of this, since a new row is held by no role ([Generating policies](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#--rows)).

## The View page

The role's View page is read only: the name, the guard, the number of users and the last change, then the permissions with Filament's check or a gray cross in place of each box. The search, the filters, the tabs and "Open all" work there, and nothing is sent. To a screen reader a count there reads "161 of 380 held". From 0.2.0, the [super admin role](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md#the-role-on-the-roles-screen) has a notice there in place of the permissions.

## Narrow columns and wide tables

The editor stays inside its form column at any window width. A table wider than the column scrolls sideways inside its group. In the cards, a long class name wraps inside its card. In the list, in a narrow window, a row's boxes wrap onto as many lines as they need, each ability keeps its place down the group, and no line is left blank. The theme's one `@source` line compiles every class this needs.

## Keyboard, screen readers and dark mode

The marks and the Shared badge are reached with Tab, and their tooltips open on focus. Counts and boxes nobody can tick carry sentences for screen readers. In dark mode the editor uses Filament's dark colors from your theme and needs no setting. These were checked in Chromium; no screen reader was run ([Limits](https://github.com/finity-labs/fin-protector/blob/main/docs/limits.md#tested-on)).

## The field on a form of your own

The Roles screen uses `FinityLabs\FinProtector\Forms\Components\PermissionsField`, and its View page `FinityLabs\FinProtector\Infolists\Components\PermissionsEntry`. A form of your own on the role model can hold the field:

```php
use FinityLabs\FinProtector\Forms\Components\PermissionsField;

PermissionsField::make('permissions'),
```

- It is drawn for the record's guard, or the current panel's for a new role. `->guard()` sets another.
- `->openGroupsUpTo(500)` sets the number of boxes up to which every group starts open.
- It loads and saves through the form's relationships, outside the record's own columns. Wrapping your own page that holds it in a transaction is up to you.
- Your own hook on it (`afterStateHydrated()`, `formatStateUsing()`) has to leave a plain list of keys. Anything else fails validation with "The permissions were not sent as a list." and nothing is written. A closure that returns `pluck('name')` gives a collection and needs `->all()`.
