# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `php artisan fin-protector:generate` writes a policy for every model that has a Filament resource: a plain class with one method per declared ability, each asking for the key the role editor offers. In an existing policy it adds the methods that are missing and changes nothing else. `--dry-run` prints what a run would do and writes nothing. `--force` with the name of a model or a resource puts the generated methods in the place of the ones written in that model's policy. See [Generating policies](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md).
- The same run creates the permission rows that are missing: one for every key the role editor offers, on the guard of each panel that offers it. `php artisan fin-protector:generate --rows` creates the rows and nothing else. It reads no policy file, runs in production and while the command is prohibited, and is the line for a deploy, after `migrate`. No row is deleted or changed. A row stored in another spelling and a key that gets no row are named on every run.
- The run registers a policy Laravel would not find by itself: the policy of a package's model, and an app model's policy that your own `Gate::guessPolicyNamesUsing()` rule does not name. It writes one `Gate::policy()` call per model into a provider of its own, `app/Providers/ProtectorPolicyServiceProvider.php`, and adds that provider to `bootstrap/providers.php`. It never edits your `AppServiceProvider`. Where it cannot edit a file safely, it prints the call or the entry to add.
- A policy file an earlier generator left for a model is registered as it is, where its methods take the model and Laravel gives no policy for it. The methods it lacks are added in place, and no second file is written.
- A run that gives a model its first policy in force says how many resources it closes that were open to every panel user, and how many roles hold at least one of their permissions. A dry run says the same beforehand.
- `php artisan fin-protector:check` lists what is missing or wrong in the policies, the declared permissions and the permission rows, each with what settles it. Errors are open doors and policies that cannot do their work: a model with no policy, a declared ability with no policy method, a policy Laravel does not use, a key claimed twice. They exit 1. Warnings, such as a key with no row, a policy method that checks an old key or a mistake in a declaration, exit 0, and 1 with `--strict`. Notes never fail. It writes nothing and runs the same in production. See [Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md).
- A `check.accept` list in the config, for the findings you want as they are, by type and subject. An accepted finding no longer fails `check`. An entry that names nothing found is a warning.
- `php artisan fin-protector:check --json` prints the same result as one object, with every finding in it.
- A full run of `fin-protector:generate` that leaves an error or a warning open says how many on its last line. A dry run says it beforehand.
- A run of `fin-protector:generate` says how many permission rows nothing declares. `check -v` lists them.
- A super admin: `super_admin.role` in the config names one role, and whoever holds it passes every check that goes through Laravel's Gate. What asks Spatie's rows or the model itself is not passed. The default is `null`, so an update makes nobody a super admin, and with Spatie's teams on nobody is one. See [The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md).
- `php artisan fin-protector:super-admin` gives a user that role and makes it where it is missing. In an app with no user it has Filament make the first one. `--list` shows who holds the role, and `--revoke` takes it away.
- While the config names the role, the Roles screen shows "Every permission" for it and does not edit, rename or delete it. Only a super admin can give a role its name, and the role select offers it to a super admin only.
- `fin-protector:check` warns where the named role does not exist, where nobody holds it, and where Spatie's teams switch it off.
- The `RequiresPermission` trait closes a page or a widget to everyone who doesn't hold its `view` key: the page answers 403 and is gone from the menu, the widget isn't drawn. The trait lists the class too. A `canAccess()` or `canView()` of your own calls `static::hasPermission()` and adds its rule. A page without the trait behaves as before. See [Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget).
- Two helpers on a class with the trait: `hasPermission()` says whether the user holds an ability, as in `static::hasPermission('export')`, and `permissionKey()` gives its key for a route, an action or a test. A name the class doesn't have is an exception.
- `fin-protector:check` reads what each page and widget checks. It warns where nothing checks a listed one (`not-enforced`), where a method of its own forgets the trait (`trait-not-called`), where the trait is on a resource or its page (`misplaced-trait`), where the trait's key has no box (`no-box`) and where a page is open in a cluster the trait closes (`open-in-cluster`). A page or a widget with a rule of its own that doesn't name its key is a note (`own-check`).
- The role editor marks a page or a widget whose permission nothing checks: "Not enforced".
- Every panel has a permission that opens it, `admin-panel.access` for a panel `admin` under the shipped key settings. The `HasPanelAccess` trait on the user model asks for it on the panel's guard, and a `canAccessPanel()` of your own calls `$this->hasPanelPermission($panel)` and adds its rule. The key is set per panel under `panels` in the config or with `->accessPermission()` on the plugin, and `false` leaves a panel without one. See [Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md).
- The role editor shows "Panel access" as the first row of each panel's tab, and says so on a tab where a role has boxes ticked and can't open the panel.
- `fin-protector:check` says where no role holds a panel's permission (`panel-unheld`), where the user model does not ask for it (`not-enforced`), and how many of the users who get in today would be refused once it does (`users-refused`). A super admin and a user who was given the permission directly are not counted. It also says where the model lacks `FilamentUser` (`no-filament-user`), where a guard's user model can't be read (`user-model-not-read`), where a panel's key can have no row (`panel-closed`) and where a left-out panel has no box (`no-box`). A panel set to `false` is a note (`panel-open`). With `--json` every finding has a `count`.
- **On an update:** an app that edits nothing gets "Panel access" as the first row of every panel's tab with the "Not enforced" mark, a row for every panel's key from `fin-protector:generate --rows`, and a warning in `check` for every panel until the user model asks for the key. No command deletes a row. So before the first `generate --rows` after the update, name the key your app checks today under `panels`, or set the panel to `false`.
- A widget that asks for a permission and that only a page shows, in its header, in its footer or on a dashboard's own list, has its box in the page's row in the role editor, or a row of its own where the page has no permission. `check` and `generate --rows` know it like any other widget. See [Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-widget-on-a-page-or-a-resource).

### Changed

- The package now requires PHP's tokenizer extension (`ext-tokenizer`), which is part of every usual PHP build.
- A run of `fin-protector:generate` no longer counts a package's model as one to look at only for the note about policies a panel registers, where the run registers the model's policy.
- What a run says it closes leaves out a resource that only panels with strict authorization carry. A missing policy refuses everyone there.
- `Nothing to generate.` is no longer printed where a model's policy could not be made.
- On a panel with `registerRolePolicy()` a page no longer builds the whole list of permissions to say who may open the Roles screen, unless the config names a discovery class.
- `same-key` also names a class with the `RequiresPermission` trait that has no box, a page under `exclude` for one.
- The role editor, `check` and `generate` ask each page which widgets it shows, without opening it. A page of yours that can't answer without a record or a signed-in user is a new `class-failed` warning, which `check --strict` fails on. It can be accepted.
- A widget only a resource shows has no row of its own any more in the role editor, unless an empty `only` left the resource no permission. Its box stands in the resource's row, and the row's checkbox takes it along. A `group` you gave such a widget no longer places it. Its key and the roles that hold it stay the same.

### Fixed

- The Roles screen read a policy as custom when it had the method for an ability with a dash (`markPaid` for `mark-paid`), because it looked for a method named like the ability. It now looks for the method Laravel calls.
- The Roles row in the editor no longer reads "Custom policy" where the package's own role policy decides.
- The first-admin seeder in the docs lacked its namespace and ended in a fatal error as printed.

## [0.1.3] - 2026-12-24

### Changed

- The README has a "What it does" section: a list of what 0.1.x does, before the first code sample.
- [Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md) says what was run: steps 1 to 3 on one app in December 2026, and steps 4 to 8 on the same app afterwards, with Shield removed. Corrected from that run: a generated policy keeps deciding only where it is the policy registered for its model, and step 5 says what our app's own naming rule for policies found, that Protector's role policy took effect with the old `RolePolicy.php` still in place and unregistered, and that it is on the role model only on a panel whose plugin asks for it. The page also said the key settings can't keep `FAQ` in capitals: in pascal case they do, and what they can't produce is `Faq`. The README's two sentences about the page say it was run on one app.

## [0.1.2] - 2026-12-22

### Fixed

- A pinned `key` that is empty or made only of blanks is a finding now, and the class's keys are built as if none was pinned. Before, each key came out as the bare name of its ability (`viewAny`, `view`), with nothing reported.
- A custom permission whose key is made only of blanks, from the config's `custom` list or from a plugin, is a finding now and is left out. Before, it was offered as a permission with no label.
- A `default_abilities` that is not an array is read as if it were left out, as the docs say, so resources keep the six default abilities. Before, every resource was left with none.
- Replicate writes the copy and its permissions in one transaction on the role model's connection. Before, with Spatie's tables on a connection other than the app's default, a copy whose permissions could not be copied stayed behind with none.

### Changed

- The docs say what `{folders}` is for a class outside `Models`, `Pages` and `Widgets`, that a key resolver that throws leaves its ability out of the editor, that a collision names a resource's model, and that the MySQL run is a local one. The README no longer says the coming-from-Shield page "takes" an app across: it describes the move.

## [0.1.1] - 2026-12-22

### Changed

- The README opens with a hero picture in place of the full-page matrix screenshot, which now sits with the other screenshots, and it carries the Packagist version and downloads badges.

## [0.1.0] - 2026-12-22

### Added

- Permissions declared next to the code they are for: every resource gets a row with the six default abilities (and the four soft-delete ones where its model uses `SoftDeletes`), and a resource, page or widget changes or adds its own with the `#[Permissions]` attribute, a static method or an `overrides` entry in the config ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md)).
- Custom permissions that belong to no class, from the config's `custom` list or from a plugin's `getCustomPermissions()`, with `exclude` and `exclude_panels` to leave a class or a whole panel out ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#custom-permissions)).
- A registry that discovers every permission on every panel and hands it out through the `FinProtector` facade: `keys()`, `permissions()`, `find()`, `entities()`, `findings()`, `collisions()` and `forget()` ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md)).
- Keys built from a template of folders, model or class, and ability, with a case setting for the names and one for the ability, so an app can keep the key names it already has, including the ones Filament Shield generates ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#keys)).
- Findings for mistakes in a declaration or in the config, and collisions for a permission claimed by more than one source: collected, never thrown, and shown in the role editor, the collisions always and the findings with debug on ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md#findings)).
- A role editor grouped by panel and navigation group, in three layouts (a matrix with one column per ability, the default; a list; cards) and two spacings (Filament's and a compact one), with a search through labels, keys, class names and packages, and Type and Package filters. Counts per group, panel and role keep their width as they change, and the page keeps room for its scrollbar, so nothing moves when a group opens ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md)).
- Selecting many boxes at once on a row, a group, a panel or the whole role; during a search or a filter it acts only on the boxes shown ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#selecting-many-boxes)).
- Marks on a row whose model has no policy or a policy with rules of its own, a Shared badge on a permission offered in more than one place, and boxes nobody can tick, such as those of two keys that differ only in case, drawn disabled with their reason ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#policy-marks)).
- A save that creates the permission row for a ticked key that has none, on the role's guard, and leaves alone every permission the editor does not list ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#saving)).
- A Roles screen on each panel that carries the plugin: a list with each role's share of the permissions and its users, Create and Edit pages, a read-only View page, Replicate and Delete, and a guard select where the panels use more than one guard ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md)).
- Access to the Roles screen through a policy on the role model, with the package's own policy switched on by `registerRolePolicy()` and the screen closed while the role model has none ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen)).
- Plugin options per panel for the Roles screen's navigation, labels, cluster and slug, and for the editor's layout and spacing (`editorLayout()` and `compactEditor()`), a role resource class of your own, and a `RolesSelect` field that gives and takes away roles on a user form ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md#plugin-options)).
- A config file for the default abilities, exclusions, custom permissions, overrides, key settings, ability labels, the four replaceable resolvers and the editor's layout and spacing, where a value the package does not know is reported as a finding ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md)).
- The interface in 59 languages; all but English were written without a native speaker's review, and corrections are welcome as pull requests ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/limits.md#languages)).
