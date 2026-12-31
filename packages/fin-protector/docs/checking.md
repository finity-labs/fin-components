# Checking

`php artisan fin-protector:check` lists what is open, broken or left over in an app's permissions. It reads what the app declares, its policies, what its pages and widgets check, the calls in the provider `fin-protector:generate` writes and the permission rows. It prints a line for what it finds, a count and an exit code a CI job can use, and it changes nothing. The command is there from 0.2.0.

```bash
php artisan fin-protector:check
```

## What it reads

- **The declarations:** every resource, page and widget the panels have, the custom permissions, the mistakes found on the way and the keys claimed twice ([The registry](https://github.com/finity-labs/fin-protector/blob/main/docs/registry.md)).
- **The policies:** which policy Laravel has for each resource's model, and that policy's file as text. A package's policy under `vendor` is read too.
- **The checks of pages and widgets:** the source of each listed page's `canAccess()` and each listed widget's `canView()`, where it is not Filament's own. It is read as text and never run. A class with the [`RequiresPermission` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget), which is there from 0.2.0 too, is looked at even where it is left out, and so is a page that is not listed in a cluster the trait closes.
- **The provider:** the `Gate::policy()` calls in `app/Providers/ProtectorPolicyServiceProvider.php`.
- **The permission rows,** on each guard a panel uses, and, where the config names a [super admin role](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md), whether it is there and held.
- **The user model** of each panel's guard: its `canAccessPanel()` as text, to say whether it asks for the panel's [access permission](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md). While it does not ask yet, the users are read too, and the method is called for each of them once per panel that is to be asked: not for a panel set to `false`, one closed by its key, or one whose key the method already names ([The count](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#the-count)).

### The console's view

A command boots no panel. A policy that a panel's plugin registers only when the panel boots is there in a request to that panel and not here. The line of a package's model with no policy says so: `a policy that only a panel registers is not seen from the console`. Where you know that such a policy decides, [accept the finding](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#accepting-a-finding).

The role model is read another way. While a panel has `registerRolePolicy()` on, a missing role policy is not reported, because the package's own decides. A role policy of your own is checked like any other. `generate` does not edit it, so its lines name an edit by hand.

## What a run prints

```text
  Error App\Models\Report  no policy, so it is open to every panel user: php artisan fin-protector:generate Report
  Error invoice.publish  App\Policies\InvoicePolicy has no method for publish, so it is open to every panel user: php artisan fin-protector:generate Invoice
  Warning App\Filament\Pages\OldPage  the entry under exclude in config/fin-protector.php matches nothing: remove the entry, or correct the name
  Warning customer.view  App\Policies\CustomerPolicy::view() checks view_customer, and the editor shows customer.view: change view_customer to customer.view in app/Policies/CustomerPolicy.php
  Warning web .. 2 keys have no row: php artisan fin-protector:generate --rows
  Note     1 policy method that does not check its key
  Note     2 rows that nothing declares, 1 held by a role: list a key under custom in config/fin-protector.php to declare it
  Note     1 key that no role holds
  Note     1 policy file in force for no model

  2 errors, 4 warnings, 4 notes.
```

An error or a warning is one line. On the left is its level and its subject, which is what an [accept entry](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#accepting-a-finding) names. On the right is what is wrong and, after a colon, what settles it. A few things are printed another way:

- **Keys with no row** are one line per guard, with the number of keys. They stand where the first such key would.
- **Notes** are one line per kind, with the number of notes.
- **Row checks that could not run** are one `Skipped` line with the reason ([With no database](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#with-no-database)).
- **A subject that ends in `.`, `?`, `!` or `:`** stands in single quotes, unless its guard follows it.

Errors come first, then warnings, the skipped part and the notes. Errors and warnings are sorted by subject, and the order is the same on every machine.

The last line is the count. The first two numbers are every error and every warning that is not accepted, each key with no row among them. The third is the number of kinds of note, so it equals the note lines above it. Then comes how many findings are accepted, as in `1 accepted.`, and `Row checks skipped.` where that is so. A run that finds nothing at all prints `Nothing found.` in place of the count.

### `-v`

```bash
php artisan fin-protector:check -v
```

With `-v` each key with no row has a line of its own, and so has each note. Accepted findings are listed last. The count is the same. This is the app of the first sample again:

```text
  Error App\Models\Report  no policy, so it is open to every panel user: php artisan fin-protector:generate Report
  Error invoice.publish  App\Policies\InvoicePolicy has no method for publish, so it is open to every panel user: php artisan fin-protector:generate Invoice
  Warning App\Filament\Pages\OldPage  the entry under exclude in config/fin-protector.php matches nothing: remove the entry, or correct the name
  Warning customer.view  App\Policies\CustomerPolicy::view() checks view_customer, and the editor shows customer.view: change view_customer to customer.view in app/Policies/CustomerPolicy.php
  Warning report.view [web]  no row on web: php artisan fin-protector:generate --rows
  Warning report.viewAny [web]  no row on web: php artisan fin-protector:generate --rows
  Note App\Policies\CustomerPolicy::update .... does not check customer.update
  Note app/Policies/OrderPolicy.php .................... in force for no model
  Note export-reports [web] ...................... declared by nothing; 1 role
  Note invoice.publish [web] ................................ no role holds it
  Note legacy.import [web] ...................... declared by nothing; 0 roles

  2 errors, 4 warnings, 4 notes.
```

### `--strict`

```bash
php artisan fin-protector:check --strict
```

It prints the same lines and is harder to pass:

| What the run found | Exit code | With `--strict` |
|---|---|---|
| Nothing, only notes, or only accepted findings | 0 | 0 |
| A warning | 0 | 1 |
| Row checks that could not run | 0 | 1 |
| An error | 1 | 1 |

### With no database

Where no database answers, or there is no permissions table, the code is still checked. The row checks are skipped: one line names them with the reason, and the count says so. The same happens where the permissions table is there and the tables of the roles are not, or can't be read: the reason then begins with `the roles could not be read` and ends with the database's message, and no finding about a row is reported, not even a key with no row.

```text
  Error App\Models\Report  no policy, so it is open to every panel user: php artisan fin-protector:generate Report
  Error invoice.publish  App\Policies\InvoicePolicy has no method for publish, so it is open to every panel user: php artisan fin-protector:generate Invoice
  Warning App\Filament\Pages\OldPage  the entry under exclude in config/fin-protector.php matches nothing: remove the entry, or correct the name
  Warning customer.view  App\Policies\CustomerPolicy::view() checks view_customer, and the editor shows customer.view: change view_customer to customer.view in app/Policies/CustomerPolicy.php
  Skipped rows . the permission tables are missing: the row checks did not run
  Note     1 policy method that does not check its key
  Note     1 policy file in force for no model

  2 errors, 2 warnings, 2 notes. Row checks skipped.
```

The exit code is then that of the code checks, and a strict run exits 1. An accept entry about a row is not called stale on such a run, because nothing could show its finding.

## What it finds

Each finding has a type. The lines don't print it: `--json` does, and an accepted finding has it on its line under `-v`. The tables give each type's subject, which is what you write into the accept list.

### Errors

An error is an open door, or a policy that cannot do its work. It exits 1.

| Type | What is wrong | Subject | What settles it |
|---|---|---|---|
| `no-policy` | Laravel gives no policy for a resource's model, or gives the policy of another model. Where a policy file looks like the model's from before a move, the line names it. | the model | `php artisan fin-protector:generate <Name>`. For a resource that declares no ability: declare one, or accept the finding. Where no policy can be written, the line gives the reason. |
| `no-method` | The policy has no method for a declared ability, or the ability can get none: it has no key, several keys, or a name that cannot be a method. | the ability's key; `<model>::<ability>` where it has no key or several | In a policy of your app: `php artisan fin-protector:generate <Name>`. In a policy the app cannot edit: stop declaring the ability, register a policy of your own for the model, or accept the finding. For an ability that can get none: correct the declaration. |
| `policy-method-not-public` | The method is there and is not public, so Laravel does not call it. | the ability's key | Make the method public, in the file the line names. |
| `policy-not-in-force` | A written policy is not the one Laravel gives for the model. | the model | What the line names: `php artisan fin-protector:generate`, the call or the entry to add, `php artisan config:cache` or `composer dump-autoload`. |
| `policy-class-gone` | A policy class is registered for the model and does not exist. A `Gate::policy()` call in the provider `generate` writes is reported for a model no resource shows too. What is not reported is under [What it does not see](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#what-it-does-not-see). | the model | Take the line out of the provider. Where the line also names `php artisan fin-protector:generate <Name>`, run that afterwards. For a call that is not in that provider: take the call out, or restore the class. |
| `policy-not-made` | Laravel has a policy for the model and could not make it: the file does not parse, or the constructor throws. The line gives PHP's message. | the model | Mend the policy. The line names the file where it is known, as it is for a file that does not parse. |
| `same-key` | Two sources have the same key, so they are one permission. One of the two can be a class with the `RequiresPermission` trait that has no box, a page under `exclude` for one: whoever holds the other's key gets in there too. | the key | Pin a key of its own on one of them, with `key` or `keys`, or rename the custom key. Where a plugin's permission is meant to open the left-out class, list the key under `custom`. |
| `case-only` | Two keys differ only in case. | the key, in any of its spellings | Pin one spelling on both, or another key on one, or rename the custom key. |
| `ability-name` | A key is also the name of an ability, so whoever holds it passes that policy check. | the key | Pin a key that is no ability's name, or rename the custom key. |

The line of a missing policy or method also says what follows from it:

- `open to every panel user`: Filament lets everyone in where a policy or a method is missing.
- `refused for everyone`: the panel has strict authorization, or it is the package's own Roles screen.
- Both, with the panels named, where the model's panels differ.

A method that is not public always refuses everyone. Where another model's policy answers, the line names the policy that decides and says neither.

### Warnings

A warning is a mistake that leaves something closed or unlisted, a method that does not check the key the editor shows, a box that decides nothing, or a line that does nothing. It exits 0, and 1 with `--strict`.

| Type | What is wrong | Subject | What settles it |
|---|---|---|---|
| `stale-key` | A policy method checks another key than the editor shows. | the key the editor shows | Change the key in the method: the line names the two keys and the file. Where the other key is meant, accept the finding. For a policy the app cannot edit: pin the key it checks, or accept the finding. |
| `answers-yes` | The whole method is `return true;`, so it answers yes to everyone. | the key the editor shows | Check the key in the method, or accept the finding. For a policy the app cannot edit: register one of your own, or accept. |
| `no-row` | A key has no permission row on a panel's guard. | the key | `php artisan fin-protector:generate --rows` |
| `row-in-another-spelling` | A key's row is stored in another spelling, so a check for the key finds no row. | the key | Pin the stored spelling with `key` or `keys`, or correct the row's name in the database. |
| `call-outranked` | A call in the provider names a policy, and another registration decides for the model. | the model | Take the line out of the provider. |
| `not-checked` | The model's policy could not be read or planned, so nothing is said of its methods. | the model | The line gives the reason, or names `php artisan fin-protector:generate --dry-run`, which gives it. |
| `no-super-admin-role` | The super admin role named in the config does not exist. | the role's name | `php artisan fin-protector:super-admin`, which makes it and gives it to a user. |
| `no-super-admin` | The role is there and nobody holds it. Whether a holder's own row still exists is not looked at. | the role's name | `php artisan fin-protector:super-admin` |
| `super-admin-with-teams` | A super admin role is named and Spatie's teams are on, so it gives nobody anything. | the role's name | Set `super_admin.role` to `null`, and use Spatie's own `Gate::before` recipe ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#the-first-admin)). |
| `not-enforced` | Nothing checks the key of a listed page or widget: Filament's own method decides, or one that is only `return true;`. The page is open to every panel user, the widget to everyone who opens a page with it. While you [list a page first and close it later](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-page-people-use-today), the line is to be expected. For a panel: the user model's `canAccessPanel()` does not ask for the panel's access permission, or the model has no such method. | the class, or the panel's id | Add the `RequiresPermission` trait. Where the line says so, take the method out first. For a package's class: put one of your own in its place, which extends it and has the trait, or accept the finding. For a panel: put the [`HasPanelAccess` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#the-trait) on the user model, or call `$this->hasPanelPermission($panel)` in its own method. Where the line says that the method calls a `hasPanelPermission()` that is not the trait's own: rename or remove that method, so that the call reaches the trait ([A rule of your own](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#a-rule-of-your-own)). |
| `trait-not-called` | The class has the trait, and a `canAccess()` or `canView()` in the trait's place does not ask it. A left-out class and a resource's own page are named too: a `no-box` or `misplaced-trait` line beside it then does not mean that the class is closed. | the class | [Call `static::hasPermission()`](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-rule-of-your-own-beside-it) in the method. |
| `misplaced-trait` | The trait is on a resource or on a resource's own page. There is no box for it, so only a super admin gets in. | the class | [Take the trait off](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#where-to-leave-it-off) and add the ability on the resource. |
| `no-box` | The [trait](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget) asks for a key the editor has no box for, or for another key than the editor shows. Each such key has a line. Also a panel under `exclude_panels`: it keeps its access permission, and the editor has no box for that, unless the key is also a `custom` entry's or another panel's. | the class, or the panel's id | What the line names: take the class out of `exclude` or the panel out of `exclude_panels`, list the key under `custom`, or pin the key the editor shows. Or take the trait off. For a panel: take it out of `exclude_panels`, or set its `access` to `false` under `panels`, or with the plugin's `accessPermission()` where that names the key. |
| `open-in-cluster` | A page that is not listed and that nothing closes stands in a cluster the trait closes. | the class | [Add the trait to the page too](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#what-it-doesnt-close), or accept the finding. |
| `no-filament-user` | The user model of a panel's guard has `canAccessPanel()` and does not implement `FilamentUser`, so Filament never asks it. One line for a model, whatever the number of its panels. | the model | Add `implements FilamentUser` to the class. |
| `user-model-not-read` | A panel's guard has no Eloquent user model that could be read, so nothing is said of who gets in. | the panel's id | The line says what could not be read. |
| `panel-unheld` | No role holds a panel's [access permission](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md), and the app has users. Once your user model asks for it, only a super admin, or a user who was given the permission directly, can open the panel. While it does not ask yet, the line says how many of the users who get in today would be refused. | the panel's id | Tick its box on the roles that open the panel. |
| `users-refused` | A role holds a panel's access permission, the user model does not ask for it yet, and some of the users who get in today would be refused once it does. A super admin and a user who was given the permission directly are not counted. The line also stands where the count says nothing, and says why: the users could not be read, a global scope hides them from the console, or the method let none of them in when it was asked there. | the panel's id | Tick the box on their roles before the user model asks for it. Where the count says nothing, compare who gets in today with the roles that hold the box yourself. |
| `panel-closed` | The key named for a panel can't be a permission name: it is empty or only digits. No role can be given it. Once your user model asks for it, only a super admin gets in. | the panel's id | Name a key that can have a row, or `false`. |
| `unmatched-accept-entry` | An accept entry names nothing that was found. | `<type>: <subject>` | Remove the entry. |
| `invalid-accept-entry` | An accept entry is written wrong, or the `check` block has a key other than `accept`. | the type as written, `check.accept`, or `check.<key>` for such a key | Correct the entry. For a key: rename it to `accept`, move its entries under `accept`, or remove it, as the line says. |

The other fifteen are the mistakes the registry finds while it reads the declarations and the config:

| Type | What is wrong |
|---|---|
| `unknown-argument` | An attribute argument or a config field the package does not read. |
| `repeated-attribute` | `#[Permissions]` twice on one class. |
| `unreadable-attribute` | An attribute whose arguments throw. |
| `method-not-callable` | A `getPermission…()` method that is not public and static, or takes arguments. |
| `method-failed` | A `getPermission…()` method that throws. |
| `invalid-value` | A value of the wrong type or shape. |
| `unknown-ability` | `only`, `except` or `keys` names an ability the class does not have. |
| `ineffective-field` | `only` or `except` on a page or a widget. |
| `misplaced-declaration` | A declaration on a resource's own page. |
| `model-not-found` | A resource whose model class does not exist. |
| `class-failed` | A class that does not load, a method of a class or of a resolver that throws, a page's or widget's own check whose source can't be read, or a page that can't name [its widgets](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-widget-on-a-page-or-a-resource) without a record or a user. For a class that does not load, the line says that it was not checked. |
| `plugin-failed` | A plugin's custom permissions, or one of them, could not be read. |
| `unmatched-config-entry` | An `exclude`, `exclude_panels`, `overrides` or `panels` entry that matches nothing. |
| `unsafe-key` | A key that can have no row: empty, only digits, too long, or with a character a permission name cannot hold. |
| `resolver-failed` | A resolver class in the config that cannot be used. |

Their subject is what the line prints after the level: mostly the class, else a key, a plugin's or a panel's id, or the name of a config entry. The line says what to correct. A mistake that several panels meet is one line with the panels named.

### Notes

A note never fails a run and cannot be accepted. It tells you something you may want to know.

| Type | What it is | Its line under `-v` |
|---|---|---|
| `custom-rule` | A policy method for a declared ability that does not name its key and is neither `stale-key` nor `answers-yes`, or a `before()` method. | `does not check customer.update`, or `may answer before any method` |
| `own-check` | A listed page or widget with a check of its own that does not name its key. | `its canAccess() does not check sales-report.view` |
| `undeclared-row` | A row on a panel's guard that nothing declares. List the key under [`custom`](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#custom) to declare it. No command deletes it. | `declared by nothing; 1 role`, with how many roles hold it |
| `unheld-key` | A key whose row no role holds. | `no role holds it` |
| `panel-open` | A panel set to `false`: it has no access permission. With the trait's own method in force on the user model it is open to everyone of its guard. Where a `canAccessPanel()` of your own is in force, also one that hands on to the trait's, the line says that the model's own method decides, and for a model without `FilamentUser` that Filament's own rule holds. | `asks for no access permission: open to everyone of the guard web` |
| `unused-policy-file` | A policy file of your app that is in force for no model. Whose policy a file is gets told from names and from what Laravel gives, so this can be wrong. | `in force for no model` |

### One line per fact

One thing can show in several places, and it is printed once:

- A model with no policy is one `no-policy` line, not one more for each missing method.
- A key with no row is `no-row`, and not also a key that no role holds.
- An ability of a resource with no key is `no-method`, and not also `unsafe-key`.
- A written policy that is not in force is `policy-not-in-force`, and its file is not also listed as unused.

## Accepting a finding

Some findings are as you want them. List them under `check` in `config/fin-protector.php`, by type and subject. A PHP comment is the place for the reason:

```php
'check' => [
    'accept' => [
        // Tags are open to every panel user on purpose.
        'no-policy' => [
            App\Models\Tag::class,
        ],
        // The package's policy has no method for it, and no button calls it.
        'no-method' => ['media.replicate'],
    ],
],
```

Every error and warning can be accepted but the two about the list itself, `unmatched-accept-entry` and `invalid-accept-entry`.

- **What an accepted finding does.** It does not change the exit code, with `--strict` either. The count says how many there are, `-v` lists them, and `--json` marks them.
- **How an entry matches.** A class name matches in any case, with or without a leading backslash. A key has to be exact. One entry accepts every finding of that type on that subject, so a `no-row` entry covers the key on every guard.
- **An entry that names nothing found** is an `unmatched-accept-entry` warning, so an old entry does not stay unseen.
- **A mistake in the list** is an `invalid-accept-entry` warning and never an exception: a type that does not exist, the type of a note, a value that is no list, a subject that is no text. A key in the `check` block that is not `accept` is one too, named as `check.<key>`: a misspelled `accept`, or a type written straight under `check`. Nothing under such a key is read. Where `accept` is there already, move the entries under it: of two keys with one name PHP keeps only the last.

`generate` does not read the list when it decides what to write. A model whose `no-policy` you accepted still gets its policy from the next full run of `fin-protector:generate`. The entry then names nothing found, and is a warning. For a resource the package is to leave alone, use [`exclude`](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#exclude).

## `--json`

```bash
php artisan fin-protector:check --json
```

It prints one object on one line and nothing else. Laid out for reading:

```json
{
    "version": 1,
    "errors": 1, "warnings": 1, "notes": 1, "accepted": 0,
    "skipped": [],
    "findings": [
        {
            "level": "error",
            "type": "no-policy",
            "subject": "App\\Models\\Report",
            "guard": null,
            "file": null,
            "text": "no policy, so it is open to every panel user",
            "way_out": "php artisan fin-protector:generate Report",
            "accepted": false
        },
        {
            "level": "warning",
            "type": "no-row",
            "subject": "report.viewAny",
            "guard": "web",
            "file": null,
            "text": "no row on web",
            "way_out": "php artisan fin-protector:generate --rows",
            "accepted": false
        },
        {
            "level": "note",
            "type": "undeclared-row",
            "subject": "export-reports",
            "guard": "web",
            "file": null,
            "text": "declared by nothing; 0 roles",
            "way_out": "list the key under custom in config/fin-protector.php to declare it",
            "accepted": false
        }
    ]
}
```

| Key | What it holds |
|---|---|
| `version` | `1`. It goes up when a key is taken away or changes its meaning, not when one is added. |
| `errors`, `warnings`, `notes`, `accepted` | The numbers of the count. `notes` is the number of kinds. |
| `skipped` | Empty, or one entry with `part`, which is `rows`, and the `reason`. |
| `findings` | Every finding in the order of the lines, each note and each accepted finding among them, with or without `-v`. |

A finding has these keys:

- `level`: `error`, `warning` or `note`.
- `type` and `subject`: what an accept entry names.
- `guard` and `file`: `null` where the finding has none. The file is given from the project's root, or as a full path where it lies outside the project, as in a package installed through a link.
- `text` and `way_out`: the two parts of the right column. `way_out` is empty where there is nothing to do.
- `accepted`: `true` or `false`.
- `count`: how many users a `panel-unheld` or `users-refused` line counted as refused. `null` on every other finding, and on a line whose count says nothing.

The exit code is that of a run without `--json`, and `--strict` works with it. `check --json -q` prints nothing, because `-q` silences the object too. The exit code stays.

## Exit codes

| Code | What it means |
|---|---|
| 0 | No error is open. With `--strict`, no warning either, and the rows were read. |
| 1 | An error is open. With `--strict`, an error or a warning, or the row checks could not run. |

A mistyped option exits 1 as well, with Symfony's message, as in every Artisan command. `check` never exits 2.

The command runs the same in production, and prohibiting `generate` does not stop it.

One case is outside these codes. Where PHP cannot compile a policy file, one with the same method twice for example, PHP ends the run with its own message and exit code 255.

## In CI

```bash
php artisan fin-protector:check
```

Run it where the database is migrated. It fails the job on an open door or a broken policy.

- With `--strict` it also fails on a warning, a page or a widget nothing checks among them, and where the rows or the roles can't be read. On a fresh database, create the rows first (`php artisan fin-protector:generate --rows`), and where a super admin role is named, seed a user who holds it. Or run a plain check.
- A job with no database checks the code and passes or fails on that. With `--strict` it always fails.
- The [accept list](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#accepting-a-finding) keeps the job green on what you want as it is.
- `--json` is for a tool that reads the findings.

`fin-protector:generate` is not the gate: it exits 0 on things `check` fails on. A full run of it ends with a line that says how many errors and warnings are still open ([Generating policies](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#what-is-still-open)).

## What it does not see

- **A class under `exclude`, or on a panel under `exclude_panels`.** It is not checked, because that is what the two settings mean. The panel's own access permission is: a left-out panel keeps it, and `no-box` says that the editor has no box. A resource you exclude can be open, and the command says nothing of it. A left-out page or widget with the `RequiresPermission` trait is named all the same: where its key has no box, where the key is also another's, and where nothing asks the trait.
- **A page's or a widget's check that stands somewhere else,** in `mount()` or in a helper method of the class. The class gets its line as if it had no such check. A warning can be accepted.
- **What a method makes of the answer.** `static::hasPermission() || true` and a `!` in front of it read as asking. So does an ability in a variable, which counts as `view`.
- **A widget that only a Blade view of yours names,** or a page only while a condition holds. The same goes for a widget a page puts in its schema with `Livewire::make()`, and for one that only a profile page or a tenant's page shows. Nothing says that its key has no box, or that the key is another class's too. With the trait it stays closed to every role. List the key under `custom`, or put the class in a folder a panel discovers widgets in. The default dashboard then draws it as well. On a login page no key opens it ([Where to leave it off](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#where-to-leave-it-off)).
- **A page that writes Filament's own check away,** with an empty `mountCanAuthorizeAccess()` for one ([What it doesn't close](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#what-it-doesnt-close)).
- **A policy that only a panel registers** ([above](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#the-consoles-view)).
- **A policy method for an ability no resource declares.**
- **A call in a provider of your own.** Only the provider `generate` writes is read for calls that do nothing.
- **A call in that provider for a model no resource shows,** as long as its policy class exists.
- **A call in that provider that does not name its two classes in place,** as with a variable or in a loop, or that is made on the Gate contract and not the facade. A policy class of such a call that is gone is found only where Laravel has it for a resource's model.
- **A call in that provider whose policy class is gone, while the provider is not loaded,** where the model has a line of its own. For a policy the next run of `generate` writes, the call is right and the line is `no-policy`. For a package's model with no policy, and for a model whose written policy is not in force, the call can name another class: the model's `no-policy` or `policy-not-in-force` is then the one line. For a package's model a run of `generate` names the call too.
- **A row on a guard no panel uses.**

## It reads only

The command reads only: it writes no file, no row and no cache entry, and starts no process. It asks no question. It asks your pages which widgets they show, and what a page's own code does for that answer is done then ([A widget on a page or a resource](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#a-widget-on-a-page-or-a-resource)).

Three things are your app's and not the command's, and it cannot promise anything for them:

- What booting the app does. An app that logs every statement gets its log lines, and a daily log can rotate.
- What a policy's constructor does. Laravel makes each policy to answer which one it has.
- A policy file PHP cannot compile, which ends the run ([Exit codes](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#exit-codes)).

## What it does not do yet

It takes no model or resource name: a run checks the whole app. It mends nothing and deletes no row. It has no line yet for the rows of a model that moved, or for who may enter a panel.
