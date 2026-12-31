# Coming from Shield

How to move an app from Filament Shield to Protector, keeping its roles, its permission rows and its policies. Protector is an alternative to Shield: use one or the other. Having both installed is not supported.

**The steps below come from our own move of one app.** Steps 1 to 3 were done there in December 2026, while the package was built. Steps 4 to 8 were run on the same app afterwards, both ways of step 5 among them, and Shield was removed. On that app Protector's plugin went onto the panel at step 1, not at step 4. One app is not every app: if a step is wrong or missing for yours, please [open an issue](https://github.com/finity-labs/fin-protector/issues).

## What carries over

- **Spatie's rows.** Roles, permissions and who holds them are in spatie/laravel-permission's tables, and Protector reads them as they are. Nothing is renamed or deleted.
- **The policies Shield generated.** They are plain Laravel classes in `app/Policies` that call `$user->can('ViewAny:Post')`. They keep deciding, each only where it is the policy registered for its model. One of ours was not: a vendor package registers its own policy for that model, so the generated file decided nothing, with Shield and without.
- **The names.** Protector builds its keys in Shield's default shape with three settings, so the editor offers each permission under the name the app already has.

What does not carry over is what Shield did at run time: its role policy, its page and widget checks, its super admin and `panel_user`, and its commands. Step 6 lists them.

## 1. Install Protector

Spatie's tables are there already. Install the package, add the theme's `@source` line and run `filament:assets`, as [Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md) says. Leave the plugin off the panel until step 4.

## 2. Keys in Shield's shape

Publish the config (`php artisan vendor:publish --tag=fin-protector-config`) and set:

```php
'keys' => [
    'format' => '{ability}:{model}',
    'case' => 'pascal',
    'ability_case' => 'pascal',
],
```

This gives Shield's defaults: the ability, a colon, then the class name of the model, page or widget, with ability and name both in pascal case: `ViewAny:Post`, `Update:Post`, `View:SalesReport`. The Roles screen's own keys become `ViewAny:Role` to `Replicate:Role`.

If your Shield config changes the separator or the case, or keys pages by something other than the class, the three settings may not match it. See [What the settings can't match](https://github.com/finity-labs/fin-protector/blob/main/docs/coming-from-shield.md#what-the-settings-cant-match).

## 3. List what the app has

Shield made permission rows for a fixed list of abilities per resource, and for every page and widget. Protector offers what the code declares. Tell it what exists, so the editor offers exactly the rows the app has:

- **Resources.** Shield's default list is twelve abilities for every resource. Protector's is six, plus the four soft-delete ones for a model that uses `SoftDeletes`. Where every resource has the same set, put that set in `default_abilities`. Where a resource differs, give it `only` and `add` under `overrides`. With `add` alone the editor would also offer abilities that have no row.
- **Pages and widgets.** Each needs an `overrides` entry, or `#[Permissions]` on the class. An empty entry gives one box, `view`.
- **Custom permissions.** Under `custom`, with each key written exactly as it is stored. Shield formats its custom keys by default (`view:system_log` becomes `View:SystemLog`); Protector stores yours as written. From 0.2.0 a key that opens a panel, like the two in the sample below, is named under `panels` instead, as `'admin' => ['access' => 'ViewAdminPanel']`, and its `custom` entry goes ([Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md)).
- **What has no rows.** Leave it out with `exclude`. Two resources on one model offer the same keys; `exclude` one of them if you want one row in the editor.

This is the config of the app we moved, trimmed. Its Shield config generated eleven abilities, without `deleteAny`:

```php
return [
    'keys' => [
        'format' => '{ability}:{model}',
        'case' => 'pascal',
        'ability_case' => 'pascal',
    ],

    // The permissions that belong to no class, as stored.
    'custom' => [
        'ViewAdminPanel' => ['label' => 'Access Admin Panel'],
        'ViewManagementPanel' => ['label' => 'Access Management Panel'],
    ],

    // A resource with no permission rows.
    'exclude' => [
        App\Filament\Resources\DemoInvoices\DemoInvoiceResource::class,
    ],

    'overrides' => [
        // Resources: "only" keeps the basic abilities that have a row, "add" lists the others.
        FinityLabs\FinCodex\Resources\ArticleResource::class => [
            'only' => ['viewAny', 'view', 'create', 'update', 'delete'],
            'add' => ['restore', 'import', 'convert', 'viewAllPanels'],
        ],
        FinityLabs\FinMail\Resources\SentEmailResource\SentEmailResource::class => [
            'only' => ['viewAny', 'view'],
            'add' => ['resend'],
        ],

        // Pages and widgets: the entry is what lists each, with "view".
        FinityLabs\FinCodex\Pages\HelpCenter::class => [],
        FinityLabs\FinSentinel\Pages\LogFileList::class => [],
        // ... one line per page and widget Shield had a row for
    ],
];
```

`config/fin-protector.php` is merged by top-level key: a `keys` block in your file replaces the package's block whole.

## 4. Swap the plugin

In each panel provider, take Shield's plugin off and put Protector's on:

```php
use FinityLabs\FinProtector\FinProtectorPlugin;

->plugins([
    // FilamentShieldPlugin::make(),   removed
    FinProtectorPlugin::make()
        ->navigationGroup('Settings')
        ->navigationSort(200),
])
```

Move the navigation group and sort you had for Shield's Roles screen to Protector's line ([plugin options](https://github.com/finity-labs/fin-protector/blob/main/docs/roles-screen.md#plugin-options)). Where the app caches Filament's components, run `php artisan filament:cache-components`. An `overrides` entry keyed by Shield's own Roles class now matches nothing, is reported, and can go.

## 5. A policy on the role model

Protector's Roles screen is closed until the role model has a policy. Shield registered `app/Policies/RolePolicy.php` itself (its `register_role_policy` setting). Laravel does not find that class for Spatie's `Role` model by its naming rule, so after Shield is gone nothing registers it. Our app sets a naming rule of its own (`Gate::guessPolicyNamesUsing()`), and that did not find it either: with Shield gone and the file in place, the role model had no policy. Two ways:

- **Keep it.** Register it yourself, and give it a `replicate` method, which the Replicate action asks for, in the style of the generated ones:

  ```php
  // AppServiceProvider::boot()
  Gate::policy(\Spatie\Permission\Models\Role::class, \App\Policies\RolePolicy::class);
  ```

  ```php
  public function replicate(AuthUser $authUser, Role $role): bool
  {
      return $authUser->can('Replicate:Role');
  }
  ```

  From 0.2.0, `php artisan fin-protector:generate` does both for a policy file an earlier generator left. Where the file's methods take the model and Laravel gives no policy for it, the run registers the file in a provider of its own and adds the methods it lacks, `replicate` among them: in that run where the class extends nothing and uses only Laravel's own `HandlesAuthorization` trait, in the next run otherwise. A file you registered yourself gets no call: the run finds it in force and takes it for the model's policy ([A policy file Laravel does not use](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#a-policy-file-laravel-does-not-use)).

- **Use Protector's.** Delete the file, and add `->registerRolePolicy()` to the plugin. The policy's six methods check `ViewAny:Role` to `Replicate:Role` under the step 2 settings. In our move the file was left in place, registered by nothing, and Protector's policy was in force: it goes onto the role model only where no other policy is found. It goes there when a panel whose plugin has the option boots, so a panel without it has no policy on the role model, where the first way's line gives one to every request ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen)).

## 6. What Shield did that the app now does

0.1.0 has no counterpart for these. 0.2.0 has one for four of them, said under each. For the others the app does each with plain Laravel and Filament:

- **Policies outside Laravel's discovery.** Shield could register a generated policy whose model Laravel's naming rule does not reach, such as a vendor package's model. Register each with `Gate::policy()` in a service provider. From 0.2.0, `php artisan fin-protector:generate` registers them in a provider of its own, for the cases it can tell ([Bringing a policy into force](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#bringing-a-policy-into-force)).
- **Page and widget checks.** Shield's `HasPageShield` and `HasWidgetShield` traits checked the page's or widget's permission in `canAccess()` and `canView()`. Remove the traits and write the check:

  ```php
  public static function canAccess(): bool
  {
      return auth()->user()?->can('View:SalesReport') ?? false;
  }
  ```

  From 0.2.0, put Protector's `RequiresPermission` trait in the place of Shield's and write no check. It asks for the key the editor shows, `View:SalesReport` under the step 2 settings, so do it once the roles hold their keys under that name ([Closing a page or a widget](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#closing-a-page-or-a-widget)).

  A page or widget of a vendor package that checked through Shield may be open to everyone once Shield is gone. Read how each package checks without it.
- **Super admin.** Shield's `super_admin` role passed every check through the Gate when its `define_via_gate` was on, or held every permission row when it was off. With the Gate: Spatie's `Gate::before` recipe ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#the-first-admin)). Without it: the role keeps the rows it holds, and gets new ones from the Roles screen, where "Select all" covers the whole role. From 0.2.0, name the role your holders have in the config, `'super_admin' => ['role' => 'super_admin']`: they then pass every check that goes through the Gate, also where they only held rows before ([The super admin](https://github.com/finity-labs/fin-protector/blob/main/docs/super-admin.md)). With the `HasPanelAccess` trait on the user model they open every panel that way, with no box ticked.
- **`panel_user`.** Shield's `HasPanelShield` trait let a user into a panel by the `panel_user` or `super_admin` role. Remove the trait and write the user model's own `canAccessPanel()`. From 0.2.0, put Protector's `HasPanelAccess` trait in its place, with no `canAccessPanel()` of your own on the class or with one that calls `$this->hasPanelPermission($panel)`, and tick "Panel access" on `panel_user`, in the tab of each panel that role opened, and on every other role that opens a panel. An app that checked a key of its own names it under `panels` and has nothing to tick. Do it in the order [Panel access](https://github.com/finity-labs/fin-protector/blob/main/docs/panel-access.md#handing-it-out) gives, so that nobody is locked out. Where Shield's `panel_user` was on, its trait also gave that role to new users. Protector gives no role by itself, so give it where your app creates users.
- **Commands.** `shield:generate`, `shield:super-admin`, `shield:seeder` and the rest have no counterpart in 0.1.0. Write new policies by hand, checking the keys the editor shows. The editor creates a permission row when a box is ticked and saved. From 0.2.0, `php artisan fin-protector:generate` writes the policies and creates the rows, and `php artisan fin-protector:generate --rows` creates the rows alone, on a deploy ([Generating policies](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md)). `php artisan fin-protector:super-admin` gives a user the super admin role the config names.

## 7. Remove Shield

```bash
composer remove bezhansalleh/filament-shield
```

Then delete `config/filament-shield.php`, and remove Shield's traits and imports from the user model, pages and widgets. The permission rows and the generated policies stay.

## 8. Check

Open a role on the Roles screen.

- The line under the editor about unlisted permissions should be empty. A name in it is a row Protector does not offer: list its class, an ability, or a custom key in step 3, or leave it, since a save never removes it.
- A role that held every permission should show every box ticked.
- With `app.debug` on, the findings box names any config entry that matched nothing and any value the package could not read.

## What the settings can't match

The three settings cover Shield's default shape. They do not produce a dot moved or dropped, `FAQ` written as `Faq`, upper snake case, a key that follows the resource class and not its model, or a word other than `view` for a page or a widget. An ability written in capitals or with an acronym (`exportPDF`) is split into a word at every capital. For such keys, give the class exact keys with `keys`, or write a key builder of your own ([resolvers](https://github.com/finity-labs/fin-protector/blob/main/docs/configuration.md#resolvers)), which replaces the three settings.

## If a step is wrong

These steps are from one app's move, read against Shield 4.3.1's source: steps 1 to 3 were done there in December 2026, and steps 4 to 8 were run afterwards, with Shield removed. If one is wrong or missing for yours, [open an issue](https://github.com/finity-labs/fin-protector/issues) with your Shield config and what the editor showed.
