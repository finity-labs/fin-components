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

Protector is an alternative to Filament Shield; having both installed is not supported. [Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md) describes the move from one to the other.

Being listed in the editor enforces nothing in 0.1.0. The editor gives and takes away permissions; whether a user may do something is still decided by the app's own policies and checks, which look up the keys the editor shows.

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
| [Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md) | Every key of `config/fin-protector.php`: abilities, exclusions, custom permissions, overrides, key settings, labels, resolvers, the editor |
| [The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md) | Layouts and spacing, search, filters, counts, selecting many boxes, policy marks, saving, the View page |
| [The Roles screen](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md) | The list, guards, Replicate and Delete, plugin options, a class of your own, teams, assigning roles to users |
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
