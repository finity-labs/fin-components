# Protector

<img class="filament-hidden" alt="finity-labs-fin-protector" src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/finity-labs-fin-protector.png">

[![FILAMENT 5.x](https://img.shields.io/badge/FILAMENT-5.x-EBB304?style=flat-square)](https://filamentphp.com/docs/5.x/panels/installation)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/finity-labs/fin-protector.svg?style=flat-square)](https://packagist.org/packages/finity-labs/fin-protector)
[![Tests](https://github.com/finity-labs/fin-protector/actions/workflows/tests.yml/badge.svg)](https://github.com/finity-labs/fin-protector/actions/workflows/tests.yml)
[![Code Style](https://github.com/finity-labs/fin-protector/actions/workflows/style.yml/badge.svg)](https://github.com/finity-labs/fin-protector/actions/workflows/style.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/finity-labs/fin-protector.svg?style=flat-square)](https://packagist.org/packages/finity-labs/fin-protector)
[![License](https://img.shields.io/badge/license-MIT-blue?style=flat-square)](https://github.com/finity-labs/fin-protector/blob/main/LICENSE)

Roles and permissions for Filament, declared on the resource, with a grouped role editor.

Protector knows every permission a Filament 5 app has. A resource gets its abilities with nothing declared; a page, a widget or a plugin declares its own, on the class or in the config. The role editor shows them by panel and navigation group, in a matrix, a list or cards, with search, filters and counts, and saves them as spatie/laravel-permission rows. 0.1.0 is three things: the registry that knows those permissions, the role editor, and a Roles screen on each panel that carries the plugin.

Protector is an alternative to Filament Shield; having both installed is not supported. [Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md) describes the move from one to the other, as it was run on one app.

Being listed in the editor enforces nothing in 0.1.0. The editor gives and takes away permissions; whether a user may do something is still decided by the app's own policies and checks, which look up the keys the editor shows.

## What it does

- **Declared on the class.** A resource gets its abilities with nothing declared: six by default, and the four soft-delete ones when its model uses `SoftDeletes`. A page or a widget is listed when it asks, with one `#[Permissions]` attribute or static methods of the same names.
- **Keys that follow the model.** `post.viewAny`, `shop.order-item.viewAny`: folders, model, ability, built from a template and a case setting in the config. A class can pin its own key, and a key builder of your own replaces the settings. Two sources that claim one key are reported as a collision.
- **A grouped role editor.** A tab per panel and rows in their navigation groups, as a matrix, a list or cards, in Filament's spacing or a compact one. Counts and "Select all" sit on every group, every tab and the whole role. The search and the two filters run in the browser and send no request.
- **Rows that say when a tick isn't the whole answer.** A resource row is marked when its model has no policy, and when the policy has rules of its own. A key Spatie can't take safely is drawn disabled, with the reason under the row.
- **A Roles screen on each panel.** The list shows each role's share of the permissions and how many users hold it, with View, Edit, Replicate and Delete. The View page is the same tree, read only. A policy for the role model ships with the package, and `registerRolePolicy()` switches it on.
- **Saves that leave the rest alone.** A tick gives the role the permission and creates its row where it's missing. Unticking takes it off the role. No permission row is ever deleted, what the editor doesn't list isn't touched, and the role and its permissions are saved in one transaction.
- **Packages bring their own.** A plugin declares custom permissions from its plugin class. A package's resources, pages and widgets sit in their navigation groups under the package's name, and the Package filter narrows the editor to one of them.
- **The host has the last word.** `overrides` in the config takes the attribute's fields for a class you can't edit. `exclude` leaves out a class or a custom permission, `exclude_panels` a whole panel. Four contracts let a class of your own do the discovery, the keys, the groups or the labels.
- **Fields for your own forms.** `RolesSelect` goes on a user form: it offers the roles the panel's Roles screen lists, and gives and takes away only those. `PermissionsField` puts the editor on a role form of your own.
- **59 languages.** Every text the screens show. English is the source; the other 58 had no native speaker's review.
- **Coming from Shield.** Three key settings build keys in Shield's default shape (`ViewAny:Post`), so the editor offers each permission under the name the app already has. [Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md) describes the move as we ran it on one app.

## Quick example

```php
use FinityLabs\FinProtector\Attributes\Permissions;

#[Permissions(add: ['publish' => 'Publish'])]
class PostResource extends Resource
{
    // ...
}
```

In the role editor, the resource's row has the six default abilities and `publish`. With the shipped key settings its keys are `post.viewAny` to `post.deleteAny`, and `post.publish`.

```php
use FinityLabs\FinProtector\FinProtectorPlugin;

$panel->plugin(FinProtectorPlugin::make()->registerRolePolicy());
```

The plugin puts the Roles screen on the panel. `registerRolePolicy()` gives the role model the package's policy, so a user whose role holds the screen's own permissions can open it.

## Installation

```bash
composer require finity-labs/fin-protector
```

Then set up Spatie's tables and `HasRoles` on the user model, add the plugin to a panel, add one `@source` line to the panel's theme, run `php artisan filament:assets`, and make the first admin. Each step is in [Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md).

## Documentation

| Guide | Covers |
|-------|--------|
| [Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md) | Requirements, Spatie's tables, the plugin, the theme, the editor's script, who may open the Roles screen, the first admin, updating |
| [Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md) | What gets a row, the `#[Permissions]` attribute, the static methods, custom permissions, leaving things out, writing the checks |
| [Generating policies](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md) | The `fin-protector:generate` command: what it writes and where, an existing policy, `--dry-run`, names and `--force`, the lines it prints, production, exit codes |
| [Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md) | The `fin-protector:check` command: what it finds and what settles each, `-v`, `--strict` and `--json`, accepting a finding, exit codes, running it in CI |
| [Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md) | Every key of `config/fin-protector.php`: abilities, exclusions, custom permissions, overrides, key settings, labels, resolvers, the editor |
| [The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md) | Layouts and spacing, search, filters, counts, selecting many boxes, policy marks, saving, the View page |
| [The Roles screen](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md) | The list, guards, Replicate and Delete, plugin options, a class of your own, teams, assigning roles to users |
| [The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md) | From 0.2.0: the role whose holders pass every check through the Gate, what it passes and what it doesn't, the `fin-protector:super-admin` command, what is not guarded |
| [Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md) | From 0.2.0: the permission that opens a panel, its key, the `HasPanelAccess` trait, a rule of your own, handing it out |
| [The registry](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md) | The `FinProtector` facade, what a permission holds, entities, findings and collisions |
| [Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md) | Moving an app from Filament Shield: keys in Shield's shape, the swap, what the app now does itself |
| [Limits](https://github.com/finity-labs/fin-protector/blob/main/docs/limits.md) | What 0.1.0 doesn't do, what is planned, what it was tested on, the languages, the editor at 500 permissions |

## Screenshots

<details>
<summary><b>Matrix</b>, the default layout: Edit and View, in Filament's spacing and in the compact one</summary>
<br>

**Edit, in Filament's spacing.** One column per ability and one row per resource, page or widget, in the panel's navigation groups, with a tab per panel.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-edit.png" alt="The role editor in the matrix layout: one column per ability and one row per resource, page or widget, in the panel's navigation groups, with a tab per panel" width="880">

**View.** The same role on its read-only View page, with Filament's check and cross icons in place of the boxes.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-view.png" alt="The matrix layout on the read-only View page, with check and cross icons in place of the boxes" width="880">

**Edit, compact.** The matrix with `editor.compact` on: the same editor in tighter spacing.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-edit-compact.png" alt="The matrix layout on the Edit page in the compact spacing" width="880">

**View, compact.** The compact matrix on the View page.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/matrix-view-compact.png" alt="The matrix layout on the View page in the compact spacing" width="880">

</details>

<details>
<summary><b>List</b>: Edit and View, in Filament's spacing and in the compact one</summary>
<br>

**Edit.** Each row's boxes in lines, every ability in the same place down a group.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-edit.png" alt="The list layout on the Edit page: each row's boxes in lines, every ability in the same place down a group" width="880">

**View.** The list layout on the View page.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-view.png" alt="The list layout on the read-only View page" width="880">

**Edit, compact.** The list with `editor.compact` on.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-edit-compact.png" alt="The list layout on the Edit page in the compact spacing" width="880">

**View, compact.** The compact list on the View page.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/list-view-compact.png" alt="The list layout on the View page in the compact spacing" width="880">

</details>

<details>
<summary><b>Cards</b>: Edit and View, in Filament's spacing and in the compact one</summary>
<br>

**Edit.** One card per resource, page or widget, its boxes two to a line.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-edit.png" alt="The cards layout on the Edit page: one card per resource, page or widget, its boxes two to a line" width="880">

**View.** The cards layout on the View page.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-view.png" alt="The cards layout on the read-only View page" width="880">

**Edit, compact.** The cards with `editor.compact` on.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-edit-compact.png" alt="The cards layout on the Edit page in the compact spacing" width="880">

**View, compact.** The compact cards on the View page.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/cards-view-compact.png" alt="The cards layout on the View page in the compact spacing" width="880">

</details>

<details>
<summary><b>The Roles list</b>: each role's share of the permissions, its users, its actions</summary>
<br>

**The list.** Each role's share of the permissions, its users, and icon buttons for View, Edit, Replicate and Delete.

<img src="https://raw.githubusercontent.com/finity-labs/fin-protector/main/docs/screenshots/roles-list.png" alt="The Roles list: each role's share of the permissions, its users, and icon buttons for View, Edit, Replicate and Delete" width="880">

</details>

## Compatibility

Tested on:

- PHP 8.2, 8.3 and 8.4
- Laravel 12 and 13
- Filament 5.12.1 and later (Filament 5 only)
- spatie/laravel-permission 6 (6.12 and later), 7 and 8
- SQLite in CI, and MySQL 8 on a developer's machine before a release
- Chromium, for the editor in the browser

The package ships in 59 languages. All but English were written without a native speaker's review; corrections are welcome as pull requests.

## What 0.1.0 doesn't do

- Being listed enforces nothing: the app's own policies and checks decide.
- No policies are generated, and there is no trait for pages and widgets: each checks its own key.
- No super admin and no commands.
- Not supported next to Shield, and no roles per team.

Planned: a policy generator, a `RequiresPermission` trait for pages and widgets, a super admin, and artisan commands. The whole list is in [Limits](https://github.com/finity-labs/fin-protector/blob/main/docs/limits.md).

## License

MIT. See [LICENSE](https://github.com/finity-labs/fin-protector/blob/main/LICENSE).

## Credits

Protector grew out of using Bezhan Salleh's [Filament Shield](https://github.com/bezhansalleh/filament-shield), a great package that set the bar for roles and permissions in Filament. Thanks to Bezhan and everyone who has worked on it.
