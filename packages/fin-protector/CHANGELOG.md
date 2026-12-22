# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
- Plugin options per panel for the Roles screen's navigation, labels, cluster and slug, a role resource class of your own, and a `RolesSelect` field that gives and takes away roles on a user form ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md#plugin-options)).
- A config file for the default abilities, exclusions, custom permissions, overrides, key settings, ability labels, the four replaceable resolvers and the editor's layout and spacing, where a value the package does not know is reported as a finding ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md)).
- The interface in 59 languages; all but English were written without a native speaker's review, and corrections are welcome as pull requests ([docs](https://github.com/finity-labs/fin-protector/blob/main/docs/limits.md#languages)).
