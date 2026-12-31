# Installation

How to put Protector into a Filament panel: the package, Spatie's tables, the plugin, the theme, the editor's script, who may open the Roles screen, and the first admin.

## Requirements

- PHP 8.2 or later
- Laravel 12 or 13
- Filament 5.12.1 or later (Filament 5 only)
- spatie/laravel-permission 6.12 or later, 7 or 8

Run Laravel 12.74.0 or later, or 13.44.1 or later: older releases are open to [GHSA-c25c-x5r7-2v5m](https://github.com/advisories/GHSA-c25c-x5r7-2v5m) and to earlier Laravel advisories. The package allows them and does not require a patched release; updating Laravel is up to you.

Protector is an alternative to Filament Shield. Having both installed is not supported. If the app has Shield, read [Coming from Shield](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md) first.

## Install the package

```bash
composer require finity-labs/fin-protector
```

The service provider registers itself.

## Spatie's tables and the user model

Protector stores nothing of its own. Roles and permissions are spatie/laravel-permission's rows. If the app does not have Spatie's tables yet, publish Spatie's migration and run it, as [Spatie's installation guide](https://spatie.be/docs/laravel-permission/v8/installation-laravel) says:

```bash
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
php artisan migrate
```

Give the user model Spatie's `HasRoles` trait:

```php
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles;
}
```

## Add the plugin to a panel

```php
use FinityLabs\FinProtector\FinProtectorPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(FinProtectorPlugin::make()->registerRolePolicy());
}
```

The plugin puts the Roles screen on the panel. Add the plugin to every panel that should have a Roles screen. Each panel reads its own options; see [The Roles screen](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md#plugin-options).

Where the app caches Filament's components, rebuild the cache after adding the plugin, or the screen is not found:

```bash
php artisan filament:cache-components
```

## The theme

The editor is styled with Tailwind classes written in the package's Blade views. The package ships no stylesheet. Your panel's theme compiles the classes, through one `@source` line:

```css
/* resources/css/filament/admin/theme.css */
@source '../../../../vendor/finity-labs/fin-protector/resources/views/**/*';
```

Then build the theme (`npm run build`).

Without a custom theme the editor is drawn, but unstyled: Filament's own stylesheet does not hold every class it uses, and it does not look as it does in the pictures. If the panel has no custom theme yet, make one with Filament's `php artisan make:filament-theme` and follow what it prints.

The bar in the Roles list's Permissions column takes the panel's primary color through the same line.

## The editor's script

The editor's code is one Alpine component, published as a Filament asset. It holds no data: keys, labels and class names travel in the page. Publish it with:

```bash
php artisan filament:assets
```

This copies it to `public/js/finity-labs/fin-protector/components/permissions-field.js`. The editor does not check that the script is there or current. With a missing or old script the editor is not drawn, or behaves as an older version did.

## Who may open the Roles screen

The screen is closed until the role model has a policy. Closed means it is hidden from the navigation and its address answers 403, with debug on or off. An ability the policy has no method for is refused to everyone. A [super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md) needs that policy too: the screen looks for it before it asks the Gate.

`->registerRolePolicy()` puts the package's own policy, `FinityLabs\FinProtector\Policies\RolePolicy`, on the role model Spatie is configured with, when the panel boots for a request. It takes a `bool`, `true` when left out: `->registerRolePolicy(false)` leaves the policy off. It never replaces a policy you registered for the class or for one of its parents, or one Laravel finds by its naming rule. The policy is put there per panel request, so outside a panel (a job, a command, a plain route) the role model has no policy from the package. The shipped policy reads its keys from the registry, so with the option on, a panel request builds the registry once. On a panel whose plugin does not ask for it, the shipped policy opens nothing, even on a long-running worker that still holds it from an earlier request to another panel.

The shipped policy has six methods. Each checks the Roles screen's own permission for its ability:

| Ability | Key, with the shipped key settings and Spatie's `Role` model |
|---|---|
| `viewAny` | `laravel-permission.role.viewAny` |
| `view` | `laravel-permission.role.view` |
| `create` | `laravel-permission.role.create` |
| `update` | `laravel-permission.role.update` |
| `delete` | `laravel-permission.role.delete` |
| `replicate` | `laravel-permission.role.replicate` |

The keys follow the key settings and the role model: with a role model of your own in `App\Models`, they read `role.viewAny` and so on. The Roles screen's row in the editor has the same six boxes whatever `default_abilities` says. To give them other names, use an `overrides` entry for the role resource, as for any other class ([Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#overrides)).

With your own policy on the role model, the screen asks it. Replicate asks for `replicate`: a policy with no `replicate` method refuses Replicate to everyone.

Filament's `skipAuthorization()` called on another resource does not open this screen. Called on the role resource, or on a class that extends it, it opens each ability the policy has a method for to every user of the panel. While the role model has no policy it still opens nothing.

## The first admin

In a new app nobody holds the Roles screen's permissions. There are three ways in, and which one is yours depends on the version and on the app.

**The command, from 0.2.0.** Name the super admin role in `config/fin-protector.php` ([publish it](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#publishing-the-config-and-the-languages) first):

```php
'super_admin' => [
    'role' => 'super_admin',
],
```

Then give the role to a user. In an app with no user, the command has Filament make the first one:

```bash
php artisan fin-protector:super-admin
```

That user passes every check that goes through the Gate, and so does everyone else who holds the role. [The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md) says what that opens and what it doesn't.

**A seeder, on every version,** for an app that wants no super admin. It gives one role the six permissions of the Roles screen and assigns it to you:

```php
namespace Database\Seeders;

use App\Models\User;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class FirstAdminSeeder extends Seeder
{
    public function run(): void
    {
        // The six keys of the Roles screen, as the registry builds them.
        $keys = array_values(RoleResource::permissionKeys());

        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }

        $role = Role::findOrCreate('admin', 'web');
        $role->givePermissionTo($keys);

        User::where('email', 'admin@example.com')->firstOrFail()->assignRole($role);
    }
}
```

Put the class into `database/seeders/FirstAdminSeeder.php` and run `php artisan db:seed --class=FirstAdminSeeder`.

Use your panel's guard in place of `web`, and your own class in place of `RoleResource` if the plugin names one. Once you are in, give the role the rest on the Roles screen.

From 0.2.0, with the `HasPanelAccess` trait on the user model, the first admin needs the panel's own permission too: add its key to `$keys`, `admin-panel.access` for a panel `admin` under the shipped key settings, or make the user a super admin ([Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md)).

**Spatie's super admin, on 0.1,** and from 0.2.0 for an app with Spatie's teams on, where the config's role gives nobody anything. It is a `Gate::before` callback that lets one role through every check ([Spatie's docs](https://spatie.be/docs/laravel-permission/v8/basic-usage/super-admin)):

```php
use Illuminate\Support\Facades\Gate;

// AppServiceProvider::boot()
Gate::before(function ($user, $ability) {
    return $user->hasRole('Super Admin') ? true : null;
});
```

From 0.2.0, don't keep the callback beside a role named in the config: only the named role is protected on the Roles screen. To change over, put the callback's role into the config and take the callback out.

The Roles screen checks for a policy on the role model before it asks the Gate, so all three ways need `->registerRolePolicy()` or a policy of your own.

## Publishing the config and the languages

```bash
php artisan vendor:publish --tag=fin-protector-config
php artisan vendor:publish --tag=fin-protector-translations
```

The config is `config/fin-protector.php`; [Configuration](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md) describes each key. The package ships in 59 languages. The language files land in `lang/vendor/fin-protector/{locale}/`. A case for zero in `roles.delete.description` or `editor.findings.heading` is never read: for zero the package shows `roles.delete.nobody` and `editor.findings.none`.

The views have a tag too:

```bash
php artisan vendor:publish --tag=fin-protector-views
```

It puts them into `resources/views/vendor/fin-protector/`, and the theme's CSS then needs a second line:

```css
@source '../../../../resources/views/vendor/fin-protector/**/*';
```

A published view does not follow an update of the package. Publish the views only to change one, and compare it with the package's after an update.

## Dark mode

Nothing to set. The views carry `dark:` classes in Filament's dark colors, which the theme compiles through the same `@source` line, and the page follows Filament's theme mode: light, dark or the system's.

## After an update

- Run `php artisan filament:assets` again: the editor's script may have changed.
- Rebuild the theme: the views may have new classes.
- Run `php artisan filament:cache-components` again where the app caches components.
- Where the config is cached, rebuild the cache (`php artisan config:cache`): a key the package added is read as missing until then.
- Reload any role page that was open during the update, or during a config change, before you save it ([The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#saving)).
