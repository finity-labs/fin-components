# The super admin

Whoever holds the role named in `config/fin-protector.php` is a super admin and passes every check that goes through Laravel's Gate, in panels, jobs, commands and plain routes. The setting and its command are there from 0.2.0. As shipped the config names no role, so nobody is a super admin, and an update doesn't change that.

## Naming the role

```php
// config/fin-protector.php
'super_admin' => [
    'role' => 'super_admin',
],
```

A config published from 0.2.0 on has this block with `null` in it: change the value there. An older file lacks the block: add it.

**Look at who holds the role first.** Everyone who holds a role of exactly this name, on any guard, is a super admin from then on. The Roles list's Users column gives the number, and `php artisan fin-protector:super-admin --list` shows who they are once the role is named. A role that is renamed to it makes its holders super admins in the same way.

Where the config is cached, run `php artisan config:cache` again. With Spatie's teams on, nobody is a super admin, whatever the setting says. Such an app can use [Spatie's own recipe](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#the-first-admin).

`php artisan fin-protector:check` warns where the role doesn't exist, where nobody holds it, and where teams switch it off ([Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#warnings)).

## What it passes, and what it doesn't

A super admin needs no permission row. What counts is whether the code asks the Gate:

| What is asked | A super admin |
|---|---|
| `$user->can()`, `Gate::allows()`, `Gate::forUser($user)`, `@can`, the `can:` middleware | passes, also for an ability nobody defined |
| A policy, for a record or a class | passes. Neither the method nor the policy's `before()` is called. |
| A gate from `Gate::define()` | passes. Its closure is not called. |
| Spatie's `permission:` and `role_or_permission:` middleware | passes, because they ask the Gate |
| A Filament action with `->authorize('publish')` or `->visible(fn () => auth()->user()->can('publish'))` | passes |
| `$user->hasPermissionTo()`, `checkPermissionTo()`, `hasAnyPermission()`, `@haspermission` | does not pass, unless the role holds the row: Spatie answers from the permission rows |
| `$user->hasRole('editor')`, the `role:` middleware, `@role` | does not pass: they ask for another role by its name |
| An action's `->hidden()` or `->visible(false)`, a rule in the model or in the action | holds for a super admin too |
| `canAccessPanel()` | is your user model's own. A super admin gets in where it says yes or asks the Gate. From 0.2.0 the [`HasPanelAccess` trait](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#the-trait) asks the Gate, so with it a super admin opens every panel. |
| A panel with `strictAuthorization()` | a missing policy or policy method still throws |
| The Roles screen | stays closed while the role model has no policy ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen)) |

**It passes every gate, also one that is no permission.** Telescope's `viewTelescope` is such a gate, so a super admin can open Telescope outside the local environment.

**Your app's own `Gate::before` is not asked for a super admin,** because Protector's rule answers first. A rule like "a banned user may do nothing" belongs in `canAccessPanel()`, in a middleware or on the action. From 0.2.0, with the `HasPanelAccess` trait, write `canAccessPanel()` yourself for that and call `$this->hasPanelPermission($panel)` beside the rule ([A rule of your own](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#a-rule-of-your-own)).

## A rule that must hold for a super admin too

Take "nobody deletes their own account". A policy's `delete` is not asked for a super admin, so the rule goes on the action in the users' table:

```php
use App\Models\User;
use Filament\Actions\DeleteAction;

DeleteAction::make()
    ->hidden(fn (User $record): bool => $record->is(auth()->user())),
```

A bulk delete in the same table doesn't read that line. A `deleting` listener on the model that returns `false` for your own account stops both.

## The role on the Roles screen

While the config names the role, and for a super admin as much as for everybody else:

- The list reads "Every permission" in place of the figures and the bar, and the View page has a notice in place of the permissions.
- The role can't be edited, renamed or deleted there, nor restored by a `RestoreAction` you add, whatever a policy of your own says. To do that, take the name out of the config first.

Its name is kept for super admins: nobody else creates a role of that name, renames one to it or copies one into it. The [role select](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md#assigning-roles-to-users) offers the role to a super admin only.

The permission rows the role holds stay, and count again once the name is out of the config. A copy under another name gets those rows and makes nobody a super admin.

## The command

```bash
php artisan fin-protector:super-admin
```

It gives a user the role, and makes the role where it is missing. In a terminal it asks who, with a search over names and email addresses. In an app with no user it runs Filament's `make:filament-user` first and gives the new user the role. It then says who got it:

```text
  User 1 (ada@example.test) is a super admin now: super_admin on web.
```

| Option | What it does |
|---|---|
| `--user=` | Names the user, by id or email address. Without a terminal it is needed: the command never picks somebody by itself. |
| `--panel=` | Names the panel whose users are meant. Needed only where the panels use more than one guard. |
| `--list` | Lists everyone who holds the role. |
| `--revoke` | Takes the role from a user, on every guard. |

With `--list`:

```text
  User 1 (ada@example.test) ................................................... super_admin on web
  User 2 (bob@example.test) ................................................... super_admin on web

  2 users hold super_admin.
```

With `--revoke` for the last one who holds it:

```text
  User 1 (ada@example.test) is no longer a super admin.
  Nobody is a super admin now. To make one: php artisan fin-protector:super-admin
```

The exit code is 0 where things are as you asked, also where the user held the role already. It is 2 where the command could not do it, as with no role named or a user it can't find. No permission row changes.

In production it does the same and asks for no confirmation. To switch it off there, call its `prohibit()` in a service provider's `boot()`:

```php
use FinityLabs\FinProtector\Commands\SuperAdminCommand;

SuperAdminCommand::prohibit($this->app->isProduction());
```

Prohibited, it prints Laravel's own warning and exits 1, with `--list` too.

## What is not guarded

**Your app's own code.** `$user->assignRole()`, a plain select on the `roles` relationship and a `PermissionsField` on a form of your own treat the role like any other. Say yourself who may use them.

**A super admin's account.** Whoever may edit users can change a super admin's email address or password, and sign in as them. Whoever may delete users can delete the account. A policy on the user model stops both:

```php
// app/Policies/UserPolicy.php
public function update(AuthUser $authUser, User $user): bool
{
    return $authUser->can('user.update') && ! $user->hasRole('super_admin');
}
```

`super_admin` is the role your config names. The policy's `delete` needs the same condition, and a `DeleteBulkAction` asks it for each user only with `->authorizeIndividualRecords()`. A super admin can still edit every user, because the policy is not asked for them.
