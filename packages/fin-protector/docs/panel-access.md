# Panel access

From 0.2.0 every panel has one permission that opens it. Once your user model asks for it, a role with its box ticked gets its holders into the panel, and nobody else gets in but a [super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md) and a user who was given the permission directly. It is a permission row like any other, so the Roles screen hands it out.

The permission decides nothing until your user model asks for it. [The trait](#the-trait) does that.

## The key

The key is built from the [key settings](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#keys), from the panel's id and the ability `access`:

| Settings | Panel `admin` |
|---|---|
| the shipped ones | `admin-panel.access` |
| `{ability}:{model}` in pascal case | `Access:AdminPanel` |

Name another key for a panel in the config, by the panel's id, or on the plugin. The plugin's option wins. A key you name is stored exactly as written.

```php
// config/fin-protector.php
'panels' => [
    'admin' => ['access' => 'ViewAdminPanel'],
    'customer' => ['access' => false],
],
```

```php
FinProtectorPlugin::make()->accessPermission('ViewAdminPanel')
```

`false` leaves a panel without an access permission. With the trait on the user model, everyone who signs in on its guard gets in. With a `canAccessPanel()` of your own, that method decides. The editor has no row for it, `generate --rows` creates none, and `php artisan fin-protector:check` notes it. Only `false` does that. A value that is neither text nor `false` is a finding, and the built key stays in force. A text that is empty or only digits can have no row: once your user model asks for it, the panel is closed to everyone but a super admin ([panels](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#panels)).

Two panels may name the same key. They share one permission then, and the editor shows the row on both tabs. Two panels whose ids build the same key, like `MyPanel` and `my_panel`, did not choose that: `check` reports the key as an error until you name a key for one of them.

## The trait

Put the trait on the user model:

```php
use Filament\Models\Contracts\FilamentUser;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    use HasPanelAccess;
    use HasRoles;
}
```

The model has to implement `FilamentUser`. Without the interface Filament never asks the trait, and `check` says so. A `canAccessPanel()` written on the class itself wins over the trait's: take yours out, or keep it and call the helper ([A rule of your own](#a-rule-of-your-own)).

The trait asks Laravel's Gate for the panel's key on the panel's guard. A super admin gets in everywhere, whichever guard the role is on. A role of another guard that holds the key opens nothing. A key with no row yet is a plain no, never an error page. With Spatie's wildcard permissions on, a role whose wildcard covers the key opens the panel too.

With Spatie's teams on, the trait asks as it does without them. Nobody is a super admin there ([The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md)), and the trait is untried with teams until roles per team are built.

## A rule of your own

Write `canAccessPanel()` yourself and call the helper in it:

```php
public function canAccessPanel(Panel $panel): bool
{
    return $this->is_active && $this->hasPanelPermission($panel);
}
```

`hasPanelPermission()` answers what the trait would. `panelPermissionKey($panel)` gives the key, or `null` for a panel without one.

A method that forgets the call decides alone. `check` reports the panel as `not-enforced` and the editor marks the row "Not enforced". `check` sees the call, not what the method makes of it. A method that calls the trait's helper, or names the key as text, reads as asking whatever it does with the answer: `$this->hasPanelPermission($panel) || true` reads as asking. The call counts for every panel: a method that calls the helper for one panel and answers the others itself reads as asking for all of them. The same holds for a child class whose method hands on to the trait's method and overrules its answer: `$this->isStaff() || parent::canAccessPanel($panel)` reads as asking. A panel such a method opens by itself has no `not-enforced` warning, no mark and no count.

Don't write a method named `hasPanelPermission()` on the model. PHP lets a method of that name hide the trait's without a word: one written on the model, one of a parent class that has the trait, or another trait's that `insteadof` prefers. Your `canAccessPanel()` then calls that one, and nothing asks for the permission. `check` reports the panel as `not-enforced` and says to rename or remove the method, and the editor marks the row "Not enforced". Don't call the trait's `canAccessPanel()` under another name either, as with `use HasPanelAccess { canAccessPanel as canAccessPanelByRole; }`: call `$this->hasPanelPermission($panel)` in your method. `check` cannot see the other call, and reports the panel as `not-enforced` although the permission is asked.

## Next to another package's trait

Two traits that both bring `canAccessPanel()` stop PHP with a fatal error. Say which one wins:

```php
use HasPanelAccess, TheirTrait {
    HasPanelAccess::canAccessPanel insteadof TheirTrait;
}
```

## Handing it out

Keep this order, so that nobody is locked out:

1. Update. Under `panels`, name the key your app checks today, or set `false` for a panel that stays open. Do it before the first `php artisan fin-protector:generate --rows` after the update: that run creates a row for every panel's key, and no command deletes a row.
2. Have a [super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md), so that somebody gets in whatever the boxes say.
3. Deploy. `php artisan fin-protector:generate --rows` creates the rows that are missing.
4. On the Roles screen, tick "Panel access" on every role that opens the panel. It is the first row of the panel's tab.
5. Run `php artisan fin-protector:check`. While the model does not ask for the key, it says how many of the users who get in today would be refused. Go on once no `users-refused` and no `panel-unheld` line is left for the panel. Where a line says that nothing can be said of who would be refused, or counts 0 refused and says that some users could not be asked, compare who gets in today with the roles that hold the box yourself, then go on: such a line can stay until step 6 is done.
6. Put the trait on the user model and take your own `canAccessPanel()` out, or keep it and call `$this->hasPanelPermission($panel)` in it.

An app whose rows exist under their own names, like `ViewAdminPanel`, pins them in step 1 and has nothing to hand out: the roles hold the rows already.

Until the model asks, `check` warns for every panel that it does not ask for the panel's key, and the editor marks the row "Not enforced". A panel set to `false` has neither. An app that only updates and edits nothing has those warnings, and one row per panel from its next `generate --rows`.

A method of your own that already names the key as text reads as asking from the start. It has no `not-enforced` warning, no mark and no count, whatever else it checks. `check` still warns with `panel-unheld` while no role holds the key. Compare its other conditions with the roles yourself before you replace it.

## What a refused user sees

Once your user model asks for the permission, Filament answers a user it refuses:

- on the login page, "These credentials do not match our records."
- inside the panel, once the box is taken away: 403 on the next page
- right after registering on a panel with registration on: 403, because Filament signs the new user in and asks nobody. Give new users a role with the box when they are created.

## In the editor

"Panel access" is the first row of the panel's tab in all three layouts. It counts in the tab's number, and the tab's "Select all" ticks it. While a role has another box ticked on the tab and not this one, the tab says "This role can't open this panel." Until your user model asks for the permission, the line tells what will be so on the day it does.

## A left-out panel

A panel under `exclude_panels` keeps its key, and the trait still asks for it. The editor has no box for it. Once your user model asks for it, a role that holds the row from before still gets in, and no role can be given it there. `check` says so. Set `'access' => false` for a panel that should be open, or `->accessPermission(false)` where the plugin names the key.

A key you name for such a panel may have a box all the same: where it is also a `custom` entry, or the key of a panel that is not left out. Once your user model asks for it, ticking that box opens the left-out panel too, and `check` says nothing of a missing box then.

## What check says

| Type | When |
|---|---|
| `not-enforced` | the user model's `canAccessPanel()` does not ask for the panel's key, or the model has no such method |
| `no-filament-user` | the model has the method and does not implement `FilamentUser` |
| `user-model-not-read` | the panel's guard has no Eloquent user model that could be read |
| `panel-unheld` | no role holds the panel's key, and the app has users. While the model does not ask yet, the line says how many would be refused |
| `users-refused` | a role holds the key, the model does not ask yet, and some of the users who get in today would be refused. Also where the count says nothing: the users could not be read, a global scope hides them from the console, or the method let none of them in there |
| `no-box` | the panel is under `exclude_panels`, and the editor offers its key nowhere |
| `panel-closed` | the key named for the panel is empty or only digits, so no role can be given it. Once your user model asks for it, only a super admin gets in |
| `panel-open` | a note: the panel is set to `false`. Where a `canAccessPanel()` of your own is in force, also one that hands on to the trait's, it says that the model's own method decides, and for a model without `FilamentUser` that Filament's own rule holds |

A plain run stays green on all of them. `--strict` fails on the warnings, and each can be [accepted](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#accepting-a-finding) by its type and its subject: the panel's id, and for `no-filament-user` the user model's class.

## The count

While the user model does not ask for a panel's key, `check` counts who would be refused: the users today's `canAccessPanel()` lets in and the permission would not. It asks the Gate on the panel's guard, as the trait will. A super admin and a user who was given the permission directly pass, so neither is counted. With `--json` the number is the finding's `count`.

- Each user model is read once, 500 users at a time, and the method is called for each user once per panel that is to be asked. A panel set to `false`, a panel closed by its key and a panel whose key the model's method already names are asked of nobody.
- It calls your model's `canAccessPanel()` from the console, each 500 users in a transaction that is rolled back. A write on the user model's own connection is taken back, chunk by chunk. Anything else the method does is not: a write on another connection, a queued job, mail, a cache write, a log line.
- The console has no request and nobody signed in. A rule that turns on either can say no there to users who get in today. Where it says no to everyone, `check` gives no number: it says that the method let none of the users in, and that nothing can be said of who would be refused. Otherwise the number leaves those users out. Compare who gets in today with the roles that hold the box yourself.
- The model's global scopes stay on, as they are when Laravel looks a user up at a login. The count covers the users the model's own query gives from the console. Where a scope hides every user there, `check` says so and gives no number. Where it hides some of them and not all, the number leaves those out, and no line says so.
- A user for whom the method throws is counted as not asked, and the line says how many.
- It is not cheap: about half a minute for 100,000 users. It runs on every `check` until the model asks for the key, and there is no switch for it. `generate` never runs it.
