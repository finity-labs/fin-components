# Limits

What 0.1.0 does not do, what is planned, what it was tested on, the state of its languages, and how fast the editor is at 500 permissions.

## What 0.1.0 doesn't do

- **Being listed enforces nothing.** The registry knows every permission, and the editor gives and takes away Spatie's rows. Whether a user may do something is decided by the app's own code: the model's policy for a resource, `canAccess()` on a page, `canView()` on a widget, `canAccessPanel()` for a panel. On a panel without strict authorization, a resource whose model has no policy is open to every user of the panel, as Filament decides, whatever the boxes say.
- **No policies are generated.** Write a model's policy by hand, checking the keys the editor shows ([Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#writing-the-checks)).
- **No trait for pages and widgets.** Each checks its own key in `canAccess()` or `canView()`. From 0.2.0 the `RequiresPermission` trait does it ([Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget)).
- **No trait for panel access.** The user model's own `canAccessPanel()` decides who opens a panel. From 0.2.0 every panel has a permission of its own and the `HasPanelAccess` trait asks for it ([Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md)).
- **No super admin.** Use Spatie's `Gate::before` recipe ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#the-first-admin)). From 0.2.0 a role named in the config makes one ([The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md)).
- **No commands.** Nothing to install, generate or seed with artisan. The editor creates a permission row when a box is ticked and saved.
- **No roles per team.** With Spatie's teams on, the Roles screen lists and writes nothing, and says why ([The Roles screen](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md#teams-and-tenancy)).
- **Not next to Shield.** Having both installed is not supported ([Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md)).
- **No row for a relation manager.** A model reached only through a relation manager has no resource and no row. A custom permission covers it.
- **The Roles list can count one too many.** On a database that compares names without case, such as MySQL with its usual collations, a role that holds a row whose name differs from an offered key only in case is counted one higher in the Roles list than in the editor. It happens after the case of the keys was changed while the old rows exist. `fin-protector:check`, from 0.2.0, names those rows.
- **Filament 5 only.** Filament 4 is not supported.

## Planned

A policy generator, a `RequiresPermission` trait for pages and widgets, a super admin, and artisan commands. No dates.

## Tested on

- PHP 8.2, 8.3 and 8.4
- Laravel 12 and 13
- Filament 5.12.1 and later
- spatie/laravel-permission 6 (6.12 and later), 7 and 8
- SQLite and MySQL 8
- Chromium, for the editor in the browser

The suite runs in CI on SQLite, on each of these PHP, Laravel and Spatie versions and on the lowest versions the package allows. On MySQL 8 it runs on a developer's machine before a release, and so do the editor's browser checks.

## Languages

The package ships in 59 languages. English is the source. The other 58 were written without a native speaker's review; corrections are welcome as pull requests. The files are under `resources/lang/<locale>/` in this repository; to change a line in your app only, publish them ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#publishing-the-config-and-the-languages)).

The docs are in English only.

## At 500 permissions

The editor is built for apps with up to about 500 permissions. Measured in headless Chromium on a 2012 laptop processor (an Intel i7-3630QM), with 500 permissions, in each layout and spacing:

- No tick, "Select all" click, search, filter, tab switch or opened group sends a request.
- A tick or a "Select all" click: under 60 ms.
- A search for a common letter: a median of about 180 to 280 ms, the list layout slowest.
- The page with every group open: about 430 to 640 ms.

At 2,000 permissions, measured once with no target, a search takes about 0.7 to 1.3 seconds and the page about one second. It works, but more slowly.
