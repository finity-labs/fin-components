# Generating policies

`php artisan fin-protector:generate` writes a policy for every model that has a Filament resource, and adds the methods an existing policy lacks. Each method asks for the permission key the role editor offers for that ability. The run also registers a policy Laravel would not find by itself, and creates the permission rows that are missing. The command is there from 0.2.0.

## What a run does

```bash
php artisan fin-protector:generate
```

With no name, a run takes every model that has a resource on any panel. A model gets one policy, however many resources and panels show it. The policy gets one method per ability those resources declare ([Declaring permissions](https://github.com/finity-labs/fin-protector/blob/main/docs/declaring-permissions.md#resources)), and each method returns what `$authUser->can()` answers for the ability's key.

For `App\Models\Post` with the six default abilities and the shipped key settings, the run writes `app/Policies/PostPolicy.php`:

```php
<?php

namespace App\Policies;

use App\Models\Post;
use Illuminate\Foundation\Auth\User as AuthUser;

class PostPolicy
{
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('post.viewAny');
    }

    public function view(AuthUser $authUser, Post $post): bool
    {
        return $authUser->can('post.view');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('post.create');
    }

    public function update(AuthUser $authUser, Post $post): bool
    {
        return $authUser->can('post.update');
    }

    public function delete(AuthUser $authUser, Post $post): bool
    {
        return $authUser->can('post.delete');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('post.deleteAny');
    }
}
```

The file is a plain class. It has no parent, no trait and no docblock, and it names no class of the package.

The parameters of a method follow its ability:

| Ability | Parameters |
|---|---|
| `viewAny`, `create`, `deleteAny`, `forceDeleteAny`, `restoreAny`, `reorder` | The acting user: `(AuthUser $authUser)` |
| `view`, `update`, `delete`, `forceDelete`, `restore`, `replicate` | The acting user and the record: `(AuthUser $authUser, Post $post)` |
| Any other | The acting user and an optional record: `(AuthUser $authUser, ?Post $post = null)` |

A method with an optional record can be asked with a record or with the model's class. The record's variable is the model's short name in camel case: `$post`, `$emailTemplate`.

An ability with a dash gets the method Laravel calls for it. `mark-paid` gives `markPaid`, and `$user->can('mark-paid', $order)` reaches it.

After the policy files a run does three more things, in this order:

- It registers each policy Laravel would not find by itself ([Bringing a policy into force](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#bringing-a-policy-into-force)).
- It creates the permission rows that are missing ([Permission rows](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#permission-rows)).
- It asks a second PHP process which policies Laravel now has in force ([After the write](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#after-the-write)), and says how many resources the run closed ([What a run closes](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#what-a-run-closes)).

What a run never does:

- It writes nothing under `vendor`, and nothing outside the project.
- It deletes no permission row and changes none.
- It never edits your `AppServiceProvider`. The calls it writes go to a provider of its own.
- It asks no question. A run in a terminal and a run in a pipeline do the same.

## Where a policy goes

The place follows the model:

| The model | Its policy |
|---|---|
| `App\Models\Post` | `app/Policies/PostPolicy.php` |
| `App\Models\Blog\Article` | `app/Policies/Blog/ArticlePolicy.php` |
| `App\Shop\Order` | `app/Shop/Policies/OrderPolicy.php` |
| `Modules\Shop\Models\Order`, with `Modules\` mapped to `modules/` | `modules/Shop/Policies/OrderPolicy.php` |
| `Spatie\Permission\Models\Role` | `app/Policies/Vendor/LaravelPermission/RolePolicy.php` |

- **A model under a `Models` folder:** `Models` becomes `Policies`, and the folders below it stay.
- **Any other model of your app:** a `Policies` folder beside the model.
- **A module's model** follows the same two rules, in the module's own folder.
- **A package's model:** in your app, under `Policies/Vendor` and the package's name after the slash, in studly case. `spatie/laravel-permission` gives `LaravelPermission`.

The place is worked out from the model's own file. A model whose file does not sit where its namespace says gets a `Skipped` line with the reason, and nothing is written for it.

### A package's model

Laravel does not find a policy under `Policies/Vendor` by itself. The run registers the policy of a package's model in the run that writes it ([Bringing a policy into force](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#bringing-a-policy-into-force)).

The line that creates such a policy also says `a policy that only a panel registers is not seen from the console`. A policy that a panel's plugin registers when the panel boots is not there for a command, so the run cannot tell whether the model has one. [Who wins later](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#who-wins-later) says which policy then decides. Where the run registers the policy, that note alone does not make the model one to look at. The model counts where the run does not register it: in production, where the call or the entry could not be written, or where the provider's call names another class. It also counts where its line has something else to say.

## Bringing a policy into force

Laravel has a policy for a model where something registered one, or where it finds one by the model's name. It finds an app model's policy at the place the run writes it to. Three kinds of policy it does not find:

- **The policy of a package's model**, under `Policies/Vendor`.
- **A policy file an earlier generator left** that nothing registers ([A policy file Laravel does not use](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#a-policy-file-laravel-does-not-use)).
- **An app model's policy under a naming rule of your own.** Where your app sets `Gate::guessPolicyNamesUsing()`, the run asks that rule. A policy the rule does not name for its model is one of these.

The run registers each of them. It writes one `Gate::policy()` call per model into a provider of its own, `app/Providers/ProtectorPolicyServiceProvider.php`, and adds that provider to `bootstrap/providers.php`.

### The provider and the list

In the app whose first run is shown under [What a run prints](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#what-a-run-prints), the provider reads:

```php
<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ProtectorPolicyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(
            \Acme\Media\Models\Album::class,
            \App\Policies\AlbumPolicy::class,
        );
        Gate::policy(
            \Acme\Media\Models\Media::class,
            \App\Policies\Vendor\Media\MediaPolicy::class,
        );
        Gate::policy(
            \Spatie\Permission\Models\Role::class,
            \App\Policies\Vendor\LaravelPermission\RolePolicy::class,
        );
    }
}
```

- The provider is written only when there is a call to put in it.
- Each call is on three lines and writes both classes in full.
- A provider of that name that is in your app already gets the calls at the end of its `boot()`.

The provider becomes the last entry of the list `bootstrap/providers.php` returns, written the way the file writes its own entries: a short name with a `use` line where the list has those, a full name where it has full names. No other byte of the file changes:

```diff
 use App\Providers\AppServiceProvider;
 use App\Providers\Filament\AdminPanelProvider;
 use App\Providers\Filament\StaffPanelProvider;
+use App\Providers\ProtectorPolicyServiceProvider;
 
 return [
     AppServiceProvider::class,
     AdminPanelProvider::class,
     StaffPanelProvider::class,
+    ProtectorPolicyServiceProvider::class,
 ];
```

### Which policies get a call

A call is written only where all of this holds:

- Laravel gives no policy for the model. The run never registers a policy over another class that is in force.
- The policy's file is on disk once the run has written its files. A new policy that could not be written gets no call. A policy the run could not add to is registered as it is.
- The policy is one of the three kinds above. An app model's policy at the place Laravel looks in gets no call and needs none.

Where the run cannot read your naming rule, or the rule throws for a model, an app model's policy at Laravel's own place gets no call. With `-v` the model's line then ends `the host's policy guess could not be read`, or `the host's policy guess could not be asked about App\Models\Post:` with the message.

### Later runs

- A later run adds calls and nothing else. No call is changed, moved or removed, also not one whose model is gone.
- A run with nothing to add changes no byte of the provider or the list, and prints nothing about them.
- A provider file that is there and not listed gets its entry on the next run that needs one of its calls in force.
- A call you delete comes back on the next run. Nothing is stored that tells a deleted call from one never written.
- A call whose policy file you deleted stays as well, and the run then exits 1 for that model until the call is taken out ([`--force`](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#--force)). Such a run does not print `Nothing to generate.`, and `php artisan fin-protector:check` reports the call as the error `policy-class-gone`, with the way out: take the line out of the provider, then run `php artisan fin-protector:generate <Name>` ([Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#errors)).

To have another policy decide for a model, register the policy you want yourself: take the call out and register yours in a provider of your own, or change the call in place. The run then finds a policy in force for the model. It writes no new file and no call, and treats your policy as the model's own ([Which policy is the model's own](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#which-policy-is-the-models-own)).

### What the run will not edit

The run changes the provider and the list only where it can follow them:

- **The list.** `bootstrap/providers.php` has to return one list, written out in square brackets or with `array(`, with nothing around it and nothing after it. A list wrapped in a call, a list built in a variable, and a file that returns in more than one place are left as they are.
- **`boot()`.** A `boot()` with a `return` in its own lines is not edited, and neither is one with no body.
- **A file that does not parse or is not writable,** and a folder that is not writable.

The run then prints what to add by hand:

- For a call, a `Not registered` line with the model, the reason, and the call, as in `add Gate::policy(\Acme\Media\Models\Media::class, \App\Policies\Vendor\Media\MediaPolicy::class); to a provider's boot()`.
- For the entry, a `Not listed` line with the provider's file, the reason, and the entry, as in `add App\Providers\ProtectorPolicyServiceProvider::class to bootstrap/providers.php`.

The model's line says that its policy is not in force, and the model counts as one to look at. The run says this on every run and exits 0. A dry run prints the same lines.

### A call of yours in the provider

Where the provider already holds a call that names another class for a model, the run leaves that call alone and writes none of its own. The model's line ends `app/Providers/ProtectorPolicyServiceProvider.php names App\Policies\OwnMediaPolicy for this model` on every run, and the model counts as one to look at. The exit code is not changed.

The run takes a call for the model's only where the call writes the model's class letter for letter, as Laravel's Gate compares it. A call that writes the model in another case registers nothing, and the run adds its own beside it.

### An app with no list of providers

An app on the older layout keeps its providers in `config/app.php` and has no `bootstrap/providers.php`. The run still writes the provider, creates no list, and prints the one entry to add:

```text
  Not listed app/Providers/ProtectorPolicyServiceProvider.php  there is no bootstrap/providers.php: add App\Providers\ProtectorPolicyServiceProvider::class to the providers list in config/app.php
```

Until the entry is there, the registered policies are not in force, and every run prints this line. Once your app loads the provider, later runs add their calls and say nothing more about the list.

### Written and listed, and still not in force

Two things can hold a policy back after the run wrote its call and its entry. The run knows both before it writes, and names the one command that mends each:

- **A cached config.** Where the config was cached before the provider was listed, Laravel reads its providers from the cache and does not load the new one. Nothing the provider registers is in force until the config is cached again. The line ends `the config is cached: run php artisan config:cache`. A cached config that already lists the provider holds nothing back.
- **An authoritative class map.** Where Composer's class map is authoritative and was made before a class was written, PHP does not find that class. This holds back a policy whose class the map lacks, an app model's new policy too, and every registered policy where the map lacks the provider. The line ends `the class map is authoritative: run composer dump-autoload`.

The phrase ends the model's `Registered` line. Where the run prints no such line for the model, it stands on the model's own line. Where both hold, the line names both, the class map first. The run writes what is due all the same, counts the model as one to look at, and exits 0. A dry run says the same, and so does every later run until the command was run.

### The one case the run registers nothing for

A package's model can have another model's policy answering for it. Under a naming rule of your own that goes by the short class name, the flat `App\Policies\MediaPolicy` of `App\Models\Media` also answers for `Acme\Media\Models\Media`. Laravel then gives a policy for the package's model, and the run writes no call over a class that is in force.

The line of the model's own policy, under `Policies/Vendor`, then ends `: register it with Gate::policy()` on every run, and the model counts as one to look at. Where the written policy is the one you want, register it in a provider of your own:

```php
use Acme\Media\Models\Media;
use App\Policies\Vendor\Media\MediaPolicy;
use Illuminate\Support\Facades\Gate;

Gate::policy(Media::class, MediaPolicy::class);
```

### Who wins later

A call in the provider is one registration among others. Laravel keeps the last one made for a model, so the order decides:

- **A package that registers a policy for its model in its provider's `boot()`:** the call wins. Your app's providers boot after a package's.
- **A package that registers in a `booted()` callback:** the package's policy wins.
- **Another provider of your app that registers a policy for the same model:** the one listed later in `bootstrap/providers.php` wins. The run adds its provider at the end of the list, so its call outranks a registration in a provider listed before it.
- **A plugin that registers a policy when its panel boots:** a panel boots after every provider, so the plugin's policy wins in a request to that panel. Everywhere else the call decides: in the console, in a queue, on a route outside the panel. A plugin that registers only where the model has no policy yet, as this package's `registerRolePolicy()` does, leaves the call in place.

### Taking the provider out again

Go in this order:

1. Take the provider's entry out of `bootstrap/providers.php`.
2. Run `php artisan config:clear`.
3. Delete `app/Providers/ProtectorPolicyServiceProvider.php`.

Deleting the file first can stop every artisan command, `config:clear` among them, where a cached config still names the provider. A later run writes the provider again where a policy still needs a call.

## An existing policy

Where Laravel already has a policy for the model and that policy is a file of your app, the run adds the methods it lacks, in that file. A policy that lacks nothing is kept.

- The new methods go at the end of the class, before its closing brace, in the order the abilities are declared.
- A method that is there is never changed, whatever it does.
- The file keeps its line ends, its tabs or blanks, and its final newline or the lack of one.
- An added method is written as a new file's methods are, whatever the file's own methods say. In a file whose methods say `User $user`, an added method still says `AuthUser $authUser`. The type and the name it is written by are described under [The user type](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#the-user-type).
- An import an added method needs goes after the file's last import.
- The edited text goes through PHP's lint before it takes the old file's place. A text that fails is not written, and the line says what PHP said. Where the lint cannot be run, an existing file is not edited; a new file is still written.
- A file is written whole or not at all. The text goes to a temporary file beside the target, whose name starts with `.fin-protector-`, and that file is then moved into place. If a run is killed in between, such a file can stay behind. Delete it.
- A policy file that is a link is written at the file the link leads to, and the link stays.
- A policy file that does not parse is not edited. Its model is `Skipped` with what PHP said, and the run exits 1.

### Which policy is the model's own

The run edits the policy Laravel gives for the model when it is one of these:

- A policy registered for the model alone, with `Gate::policy()` or with the model's `#[UsePolicy]` attribute, wherever its file is.
- The policy Laravel finds by the model's name.
- After a model moved: its old policy, where that still answers and no model is left that the policy is named for. The line says where the policy would normally sit.

Any other policy belongs to something else, and the run does not edit it:

- **Another model's policy of the same name.** Where the flat `App\Policies\OrderPolicy` of `App\Models\Order` also answers for `App\Models\Shop\Order`, the second model gets a policy of its own at its place, and the line says whose policy answered until now.
- **A parent class's policy.** Nothing is written. The line names the parent and says what the policy lacks for this model.
- **A policy that answers for more than one model.** One flat `App\Policies\PostPolicy` that answers for `App\Models\Blog\Post` and `App\Models\News\Post` is such a policy. Nothing is written for either model, and each line says so.
- **A policy that lives in a package.** It is never edited. A complete one is kept. Otherwise the line names the package and what the policy lacks.
- **A policy under a name the run does not expect.** A naming rule of your own can give one model a class that fits none of the above. Nothing is written. The line is `Skipped`, says `is in force for this model under a name the run does not expect, and is not edited` after the class, then what the policy lacks, and the model counts as one to look at. Register that class for the model with `Gate::policy()` and it is the model's own.

### The role model

While `registerRolePolicy()` is on for a panel ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen)), the run writes nothing for the role model:

- With no role policy of your own in force, its line is `Skipped` with `the shipped role policy decides (registerRolePolicy)`.
- With your own role policy in force, the line names that class and the methods it lacks, as in `registerRolePolicy() is on, and App\Policies\RolePolicy is in force; it lacks replicate`. The file is left alone.

With the option off on every panel, the role model is a package's model like any other. With no role policy of your own, the run writes `app/Policies/Vendor/LaravelPermission/RolePolicy.php` and registers it, and that file then decides who may open the Roles screen.

### A policy file Laravel does not use

A policy file can sit at the model's place and not be in force: Laravel gives another policy for the model, or none. The run reads such a file as text and does not load its class. It still adds what is missing there. Where the policy is one that gets a call, the run registers it in the same run. Otherwise the model's line says on every run that the policy is not in force.

A policy file can also sit somewhere else. Where a model has no policy and no file at its place, the run looks for a file an earlier generator may have left for it: a file named after the model, as `AlbumPolicy.php`, under a `Policies` folder of your app, whose class nothing registers and that is named for no model that exists. The run reads which model the file's own methods take, by the type of their record parameter:

- **One file whose methods take the model:** it is the model's policy. The run registers it as it is, adds the methods it lacks in place, and writes no second file. Nothing in it is rewritten without `--force`.
- **A file whose methods take another model, two models, or none:** a `Looks moved` line names the file, and the run writes a fresh policy at the model's place.
- **Several files whose methods take the model:** the run cannot tell which is the model's. A `Looks moved` line names each and says `each take this model, so none is registered: register the one you want with Gate::policy()`, and the run writes a fresh policy at the model's place.

A policy at the model's own place wins. Once a file is there, the run looks for no old file, and an old file beside it is never registered over it.

One case is refused. Where the class of a policy that is not in force extends another or uses a trait, and its own text lacks a declared method, the run cannot tell whether the method is inherited. It adds nothing, says why, and exits 1. The file is still registered in that run where it gets a call, so the next run finds the policy in force, counts what the class inherits as there, adds the methods, and exits 0.

There is one exception. A class that extends nothing and uses only Laravel's own `Illuminate\Auth\Access\HandlesAuthorization` trait is read whole: the trait's four methods are taken as read, and the run adds what is missing in the first run.

## What a run reports and leaves alone

A run says these on the model's line and changes nothing about them:

- **A method that does not name its key.** `viewAny does not name blog.post.viewAny`: the method is there, and the key the editor offers is not among its strings.
- **A method for an ability no resource declares.** It is reported where it is a public method written in the file, and its strings hold the key Protector builds for the model and that method's name. A helper, or a method written to another key pattern, gets no line.
- **A method that is not public.** Laravel cannot call it. The run adds no second method of that name.
- **A `before()` method**, only with `-v`: `it has a before() method, which may answer first`.

Three kinds of ability get no method, and the line says which. The run writes the other methods and exits 1. Where the policy is one the run never edits, this is a report like the rest.

- **An ability with two keys.** Two resources of one model can give one ability two different keys. The line names both.
- **An ability with no key.**
- **An ability whose name cannot be a method**, such as `before` or a name with two leading underscores.

A resource that declares no ability and has no policy gets a line without `-v`: `Skipped` with `no ability is declared, so no policy is written and the resource stays open`. The model counts as one to look at, and the run exits 0.

## Permission rows

A run creates the permission rows that are missing. These are the rows the role editor creates when a box is ticked and saved:

- A row for every key the editor offers, on the guard of each panel that offers it: the keys of resources, pages and widgets, and custom keys.
- A guard that two panels share is taken once, with the keys of both.
- A custom key belongs to no panel and gets a row on every panel's guard.
- A guard no panel uses gets no row.

A run narrowed by names creates only the rows of the named models. A page, a widget and a custom key belong to no model and get no row from such a run.

Rows are only created. A run deletes no row and changes none, and it gives no role a permission: a new row is held by nobody until a role is given it.

Each guard gets one `Rows` line with the number of rows created. With `-v` each created key gets a `Row` line, and a guard with nothing due gets a `Rows` line that says `nothing to create`.

### A row stored in another spelling

Whether two names are one row is your database's to say, by the collation of the `name` column. A collation can take upper and lower case for the same letter, an accented letter for the plain one, `ß` for `ss`, or a name with a trailing blank for the name without.

Where a key's row is stored in another spelling, the run creates no second row. It prints a `Twin` line for the key on every run, with `stored as <stored name> on <guard>: a check for <key> finds no row`, and counts it as one to look at. The exit code is not changed.

### A key that gets no row

A key the editor draws disabled gets no row. A `Refused` line names it on every run, with `no row on <guard>:` and the reason, and counts as one to look at. The exit code is not changed. The reasons:

- `the key is empty`. This line has no key after `Refused`.
- `the key is made of digits only`
- `the key holds *, a comma or |`
- `the key is longer than 255 characters`, or than the default string length your app sets
- `it differs from <other key> only by case`

### One transaction

The rows of a run are written in one transaction, for every guard. Where an insert fails, no row of the run stays, each guard's line says `not created:` with the reason, and the run exits 1. The files a full run wrote stay written.

### No database, no tables

A full run still writes its files. Each guard's line says `skipped:` with the reason, as in `skipped: the permission tables are missing`, and the run exits 1. A dry run says `not looked at:` with the same reason and exits 0.

## The options

### `--dry-run`

```bash
php artisan fin-protector:generate --dry-run
```

It prints what a run would do and writes nothing: no file and no row. Its lines are `Would create`, `Would add` and `Would replace` for the policies, `Would register` and `Would list` for the provider, and a `Rows` line per guard that says how many rows would be created. It starts no second process.

### Names

```bash
php artisan fin-protector:generate Post
php artisan fin-protector:generate PostResource
php artisan fin-protector:generate App/Models/Post
php artisan fin-protector:generate Post Comment
```

A name is a model or a resource, by its full or its short class name. It narrows the run to that model, and a run takes any number of names. A name is matched without regard to case, `/` is taken for `\`, and a leading `\` is dropped. The first three lines above all stand for `App\Models\Post`.

A name that matches nothing ends the run with `No model or resource is named Nope.` and exit code 2, before anything is written. A short name that fits more than one model is refused the same way, with the models listed. The full name settles it.

### `--force`

```bash
php artisan fin-protector:generate --force Comment
```

With `--force` a run also writes over methods that are already there. It needs a name: with none, the run ends with `--force needs the name of a model or a resource.` and exit code 2.

In the policy file of each model you name, every method for a declared ability that the file writes itself is replaced by what a fresh run writes:

- The whole method is replaced, signature included. The acting user becomes `$authUser`, with the type described under [The user type](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#the-user-type), under the name the file imports that class by.
- What stands above the method stays: a comment, a docblock, an attribute. So does every other line of the file.
- The line names the methods it changed, and only those. A method that already is what a fresh run writes is left as it is and is not named. Where every one already is, the line is `Kept` with `its methods are the generated ones already`.
- A method the class inherits or takes from a trait is not written into the file. The line says which.
- A method that overrides a parent's or implements an interface's is not replaced. The line says which, the others are still replaced, and the run exits 1.
- A method for no declared ability is not touched.
- Methods the policy lacks are added in the same pass. A model with no policy gets a new one, as in any run.
- A policy in a package, a parent's policy and a shared policy are not edited, and nothing is written for the role model while `registerRolePolicy()` is on.

To see first what would go, add `--dry-run`:

```bash
php artisan fin-protector:generate --force --dry-run Comment
```

Under the `Would replace` line it prints each method it would replace as it stands in the file:

```text
  Would replace app/Policies/CommentPolicy.php ................. viewAny, view
  viewAny, as it stands:
          public function viewAny(Member $member): bool
          {
              return $member->can('comment.viewAny');
          }
  view, as it stands:
          public function view(Member $member, Comment $comment): bool
          {
              if ($this->wrote($member, $comment)) {
                  return true;
              }

              return $member->can('comment.view');
          }

  Dry run: nothing was written.
  1 model: 0 to create, 0 to add to, 1 to replace in, 0 kept, 0 skipped.
```

A forced run that writes shows no old text. Commit your policies before you force.

Deleting a policy file and running the command again gives a fresh file too. Where Composer's optimised class map still names the deleted file, run `composer dump-autoload` first. Until then the model's line is `Skipped` with `its policy could not be made:` and PHP's `Failed to open stream`, and the run exits 1.

A policy the run registered needs one step more: take its call out of the provider as well. While the call is there, Laravel has a class registered that does not exist. The model's line is `Skipped` with `its policy could not be made: Target class [App\Policies\PostPolicy] does not exist.`, and the run exits 1. With the call gone, the next run writes the file and the call again.

### `--rows`

```bash
php artisan fin-protector:generate --rows
```

It creates the missing permission rows and nothing else ([Permission rows](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#permission-rows)). It neither reads nor writes a policy file, in any environment, and it starts no second process. It loads no policy class, so it also runs beside a policy file PHP cannot compile.

- **With `--dry-run`** it prints what it would create, creates nothing and exits 0.
- **With a name** it creates the rows of the named models only.
- **With `--force`** it does not run. It ends with `--rows cannot be combined with --force: --force is about methods.` and exit code 2, before anything is read.
- **With no database, or without the permission tables,** it ends with `The rows could not be created:` and the reason, and exit code 2. A dry run says the rows were not looked at and exits 0.
- **In production** it runs as anywhere, and it runs while the command is prohibited ([Production, and prohibiting the command](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#production-and-prohibiting-the-command)).

A row run closes on `No rows to create.` where nothing is due. Otherwise it closes on the number, as in `2 rows created.`, and a dry run on `Dry run: no row was created.` and `2 rows to create.`

On a deploy, run `php artisan fin-protector:generate --rows` after `migrate`. A row run needs no restart after it. A new row is held by no role, so every check answers as it did before. Queue workers and Octane come into it when a role's permissions change ([The role editor](https://github.com/finity-labs/fin-protector/blob/main/docs/editor.md#saving)).

## What a run prints

A run prints one line per model that has something to say, then the provider's lines and the rows' lines, then its closing lines. The first word of a line says what happened:

| First word | What it means |
|---|---|
| `Created` | A new policy file was written. The line gives the number of methods. |
| `Added` | Methods were added to an existing file. The line names them. |
| `Replaced` | Under `--force`, methods were replaced. The line names them. |
| `Kept` | Nothing was written. The line is shown only with `-v`, unless it has something to say. |
| `Skipped` | Nothing could or may be written. The line says why. |
| `Would create`, `Would add`, `Would replace` | A dry run's words for the first three. |
| `Missing` | In production, a file write that is due was not made. |
| `Looks moved` | A model has no policy, and a policy file elsewhere in your app looks like its policy from before a move. |
| `Registered` | A `Gate::policy()` call was added to the provider. The line names the model, the policy and the provider's file. |
| `Listed` | The provider was added to `bootstrap/providers.php`. |
| `Would register`, `Would list` | A dry run's words for the two. |
| `Not registered` | A call is due and could not be written. The line says why, and gives the call to add. |
| `Not listed` | The entry is due and could not be written. The line says why, and gives the entry to add. |
| `Rows` | One line per guard: how many rows were created. |
| `Row` | With `-v`, a created key. |
| `Twin` | A key whose row is stored in another spelling. |
| `Refused` | A key that gets no row. The line says why. |

After the first word comes the file, from the project root, or the model's class where no file of your app is concerned. A `Rows` line names the guard there, and a `Row`, `Twin` or `Refused` line the key. What the run has to say follows the detail, joined by semicolons. Laravel fills the space between the two with dots. A line wider than the terminal has two blanks there.

The lines come in the order the run does its work: the models' lines, then `Registered` and `Listed`, then `Rows` with its `Row`, `Twin` and `Refused` lines, then what the second process found, then what the run closes, then the closing lines. The closing lines end with the rows nothing declares, the count and what is still open.

A `Looks moved` line stands above the model's own line and names the old file. The run still writes the new policy at the model's place and leaves the old file as it is. Move your rules over by hand.

`-v` also lists the policies that are kept with nothing to say and, after a write, each written policy that Laravel has in force, with its class.

The count's numbers add up to the number of models. "To look at" counts the models whose line says more than what was done, each `Twin` and each `Refused` line, and a `Not listed` line. A model counts once, however many lines name it. A package's model whose policy the run registers does not count for the note about the console alone. "To look at" is left out when there are none.

Directly before the count a run says how many permission rows nothing declares, on the guards the panels use: `2 rows that nothing declares: php artisan fin-protector:check -v lists them.` A run with a name and a `--rows` run print the line too, and the number is always the whole app's. A `--rows` run prints it before the number of rows. The line is left out where there are no such rows or the rows could not be read. It does not count as one to look at, and no run changes the number.

After the count, a full run that leaves an error or a warning open says so on its last line ([What is still open](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#what-is-still-open)).

A first run, in an app with two panels on two guards, two models of a package, a policy file an earlier generator left for one of them, a policy of its own with an old key in it, and the Roles screen:

```text
  Added app/Policies/AlbumPolicy.php ............................... deleteAny
  Created app/Policies/Vendor/Media/MediaPolicy.php  6 methods; a policy that only a panel registers is not seen from the console
  Created app/Policies/PostPolicy.php .............................. 6 methods
  Kept app/Policies/CommentPolicy.php ........ view does not name comment.view
  Created app/Policies/Vendor/LaravelPermission/RolePolicy.php  6 methods; a policy that only a panel registers is not seen from the console
  Registered Acme\Media\Models\Album  App\Policies\AlbumPolicy in app/Providers/ProtectorPolicyServiceProvider.php
  Registered Acme\Media\Models\Media  App\Policies\Vendor\Media\MediaPolicy in app/Providers/ProtectorPolicyServiceProvider.php
  Registered Spatie\Permission\Models\Role  App\Policies\Vendor\LaravelPermission\RolePolicy in app/Providers/ProtectorPolicyServiceProvider.php
  Listed app/Providers/ProtectorPolicyServiceProvider.php  bootstrap/providers.php
  Rows web ........................................................ 32 created
  Rows staff ....................................................... 7 created

  Laravel resolves the written policy for 4 of 4 models.
  This run closes 4 resources that were open to every panel user.
  No role holds any of their permissions.
  5 models: 3 created, 1 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.
  Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.
```

The next run in the same app:

```text
  Kept app/Policies/CommentPolicy.php ........ view does not name comment.view

  Nothing to generate.
  5 models: 0 created, 0 added to, 0 replaced, 5 kept, 0 skipped. 1 to look at.
  Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.
```

`Nothing to generate.` is printed only where no file, no call, no entry and no row is due. A call or an entry that could not be written is due all the same, so a run with a `Not registered` or a `Not listed` line does not print it. Where nothing else is due, a dry run of it does not print `Dry run: nothing was written.` either. A run does not print `Nothing to generate.` where a model's policy could not be made either: its class is gone, its file does not parse, or its constructor throws. That holds for a dry run, which exits 0, and for a real run, which exits 1.

### What is still open

A run settles what it can write. Where it leaves an error or a warning that `php artisan fin-protector:check` reports, the ones about the super admin role and about pages and widgets included, its last line gives both numbers. In a real run and in production it reads `Still open: 0 errors, 1 warning. Run php artisan fin-protector:check.` A dry run says it beforehand. The end of a dry run:

```text
  Dry run: nothing was written.
  2 rows that nothing declares: php artisan fin-protector:check -v lists them.
  6 models: 3 to create, 1 to add to, 0 to replace in, 0 kept, 2 skipped. 3 to look at.
  A run would leave open: 4 errors, 8 warnings.
```

The end of the real run after it:

```text
  2 rows that nothing declares: php artisan fin-protector:check -v lists them.
  6 models: 3 created, 1 added to, 0 replaced, 0 kept, 2 skipped. 3 to look at.
  Still open: 4 errors, 8 warnings. Run php artisan fin-protector:check.
```

- **Only a full run prints it:** no run with a name, so none with `--force`, and no `--rows` run.
- **It is printed only where something is left.** Where both numbers are 0 there is no line.
- **It counts what the run itself settles.** A finding counts as open unless the run settles it, so the line can name more than a later `check` finds, and never less.
- **An accepted finding is not counted** ([Accepting a finding](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#accepting-a-finding)). The run reads the accept list for this line and for nothing else: a model whose missing policy you accepted still gets one.
- **In production** no file is written, so only missing rows are settled.
- **The exit code and the count stay as they are.**

A dry run and the real run after it give the same numbers, but for what a dry run cannot know: a write that fails, a registered class that fails to load, and what the second process finds. The real run then names a higher number and says why on a line of its own. Where a run cannot ask, the finding counts as open: in a dry run where your app's naming rule could not be read, and in a real run whose second process gave no answer.

## What a run closes

On a panel without strict authorization, a resource whose model has no policy is open to every user of the panel. A run that gives such a model its first policy in force closes the resource: from then on only a user who holds its permissions gets in. The run says so in two sentences, after the second process's sentence and before the count:

```text
  This run closes 4 resources that were open to every panel user.
  No role holds any of their permissions.
```

- **The first sentence** counts the resources. For one it reads `This run closes 1 resource that was open to every panel user.`
- **The second sentence** counts the roles that hold at least one of those resources' permissions, as in `1 of 2 roles holds at least one of their permissions.` Where none does, it reads `No role holds any of their permissions.`
- **With `-v`** a third sentence names the roles that hold none: `Roles that hold none: editor, manager.`
- **A dry run** says it before anything is written: `A run would close 4 resources that are open to every panel user.`

A run says it whenever it gives at least one model its first policy in force, also a run that only lists a provider that was there. A run in production says nothing of it, and neither does a row run. Nothing is asked, and nothing is remembered: a second run says nothing, and a later run that closes another resource says it again.

What is counted:

- **A resource counts** where its model had no policy in force before the run and has one after it. In a real run "after" is what the second process answered: a policy with a `Not in force` or a `Does not load` line is not counted, and neither is a model the process gave no answer for. A policy with a `Not callable` line is in force, and counts.
- **A resource on a panel with strict authorization does not count.** A missing policy refuses everyone there, so the run closes nothing. A model on a strict and on a plain panel counts for the plain one.
- **Resources are counted, not models.** A model that two resources show counts twice, and so does one resource on two panels.
- **Not counted:** a resource whose model had a policy and only gets methods added; a policy that is written and not in force; a model that waits for `php artisan config:cache` or `composer dump-autoload`; a model whose call or entry could not be written; a model whose call in the provider names another class. The resources of a model that waits close when that command is run, and no run counts them.
- **The Roles screen is never counted.** It is closed until the role model has a policy, so the role model's first policy opens it to the roles that hold its permissions and closes nothing. A resource of your own for the role model counts like any other, unless its class extends the package's Roles resource.
- **The roles** are those of the guards whose panels show the counted resources, in every team. A role counts where it held one of those resources' permissions before the run, by the key's own row: a row stored in another spelling does not count.
- **The console's view decides.** A model whose only policy is one a panel registers when it boots has no policy for a command, so the run counts its resources as closed.

Where something cannot be counted, the run says so in the sentence's place:

- `The roles were not counted:` with the reason, where there is no database, the permission tables are missing, or the role table cannot be read.
- `What this run closes could not be counted:` with the reason, where the second process could not be asked. The second sentence is then left out.
- `What a run would close could not be counted: the host's policy guess could not be read.`, in a dry run, where your app's naming rule cannot be read and an app model gets its first policy at its place. The real run counts by what the second process answers.

A dry run and the real run after it print the same two counts, with one limit: the plan is all a dry run has, and there are things a dry run cannot know. A write can fail when it is made, a registered class can fail to load, and the second process can find a policy not in force that the plan took to come into force. The real run reports each on a line of its own, and its count is then lower than the dry run's.

## After the write

The process that wrote a policy cannot ask Laravel about it: it looked for the class before the file was there, and it gets the same answer again. So after a run that wrote a policy file, a call or the provider's entry, the command starts your app's `artisan` once more, in a second PHP process, and asks it which policy Laravel gives for each model. It asks about every model the run wrote a policy file or a call for and, where the run listed the provider, about every model that provider registers. A dry run, a row run and a run that wrote no file start no such process.

The run then says in one sentence how that went: `Laravel resolves the written policy for 4 of 4 models.` A written file gets a line of its own only where something is open:

| Line | What it means | What to do |
|---|---|---|
| `Not in force` | Laravel gives no policy for the model, gives another class, or loads the class from another file. The line says which. | Where the line ends `run php artisan config:cache` or `run composer dump-autoload`, do that. Where it ends `register it with Gate::policy()`, register the policy yourself ([above](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#the-one-case-the-run-registers-nothing-for)). The exit code is not changed. |
| `Does not load` | PHP could not load the written class. The line says what PHP said. | Fix the file. The run exits 1. |
| `Not callable` | Laravel cannot call a method the run just wrote. The line names it. | Open the file and look at that method. The run exits 1. |
| `Not checked` | The second process gave no answer for this model. | Run the command again. The model's line then says whether its policy is in force. |

Where the second process cannot be started or read, the run says `The written policies could not be checked:` with the reason. The files are written, and the exit code is not changed.

A policy that is written and not in force says so on every later run, on the model's line, until Laravel has it in force.

## The user type

The acting user is `$authUser` in every method the run writes, and each method asks `$authUser` for its key. Its type is Laravel's base user class, `Illuminate\Foundation\Auth\User`, which a new file imports as `AuthUser`. The user class of a panel's guard is read from the config, and where it extends the base class the type stays the base class.

- **A panel whose user class does not extend the base class, or whose guard leads to no user class:** the type is the contract `Illuminate\Contracts\Auth\Access\Authorizable` in the policy of every model that panel shows. `-v` says why.
- **The user model's own policy:** the record is `$user`, as in `view(AuthUser $authUser, User $user)`. Both classes are imported.
- **A model called `AuthUser`:** the base class is imported as `AuthUser`, the model is written in full, and the record is `$model`.
- **An existing file:** the type is written by the name the file already has for the class, whatever that name is. Where the file has none, the import is added as `AuthUser`. Where that name is taken in the file, the class is written in full, with a leading backslash. The contract goes the same way under its own short name. This holds for an added method ([An existing policy](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#an-existing-policy)) and for a method `--force` writes.

## Production, and prohibiting the command

In production the command writes no file. Each file write that is due is a `Missing` line: a policy file, a call with `not registered in production:` and the model, the provider's entry with `not listed in production`. The run says `Production: no file was written.` and exits 1. Permission rows are created in production as anywhere:

```text
  Missing app/Policies/PostPolicy.php ... not created in production: 6 methods
  Missing app/Providers/ProtectorPolicyServiceProvider.php  not registered in production: Acme\Media\Models\Tag
  Rows web ......................................................... 1 created

  Production: no file was written.
  6 models: 1 missing, 5 kept, 0 skipped.
```

A deploy script can tell from the exit code that files are missing. Where nothing is due, the run exits 0. `--dry-run` works in production as anywhere. Generate in development and commit the files: the policies, `app/Providers/ProtectorPolicyServiceProvider.php` and `bootstrap/providers.php`. On the server, run `php artisan fin-protector:generate --rows` after `migrate`.

To switch the command off, prohibit it in a service provider's `boot()`:

```php
use FinityLabs\FinProtector\Commands\GenerateCommand;

GenerateCommand::prohibit($this->app->isProduction());
```

A prohibited command prints Laravel's own warning, writes nothing and exits 1. The switch stops the run that writes files: a run with `--rows` is not stopped and creates its rows.

## Exit codes

| Code | What it means |
|---|---|
| 0 | Everything that was due is written, or nothing was due. A run that only reports exits 0 too. |
| 1 | A file, a method or a row the run had to write was not written, or the run that writes files is prohibited. |
| 2 | The run could not start. Nothing is written. |

What ends in 2:

- `--force` with no name, a name that matches nothing, a name that fits more than one model.
- `--rows` with `--force`.
- `--rows` with no database or without the permission tables.

A mistyped option exits 1 with Symfony's message, as in every Artisan command.

What ends in 1:

- The command is prohibited, and the run is not a `--rows` run.
- In production, a file write is due: a policy, a call, the provider or its entry.
- An existing policy does not parse while methods are due.
- Laravel cannot make the policy it has for a model. The line says `its policy could not be made:` with what PHP said.
- The file or its folder is not writable.
- The file changed while the run was at work.
- The edited text does not pass PHP's lint.
- A policy file that is not in force lacks a method, and its class extends another or uses a trait other than Laravel's `HandlesAuthorization` alone. Where the file gets a call it is registered in that run, and the next run adds the methods.
- `--force` meets a method that overrides a parent's or implements an interface's.
- Two models would write one file.
- An ability has two keys, no key, or a name that cannot be a method.
- A written file does not load, or Laravel cannot call a method the run wrote.
- A resource's model class does not exist.
- A run that writes files finds no database or no permission tables. Its files are written, and the rows are skipped.
- An insert of a row fails. No row of the run stays.

What is reported and still ends in 0:

- A written policy that is not in force. The run wrote what it could, and the line names what is left to do: `php artisan config:cache`, `composer dump-autoload`, or the call to add.
- A call or an entry that could not be written, and a call in the provider that names another class for the model.
- A row stored in another spelling, and a key that gets no row.
- A package's policy that lacks methods, a parent's policy, a shared policy, a policy under a name the run does not expect, and the role model's skip.
- A method that does not name its key, a method for an ability no resource declares, a method that is not public.
- `--force` where nothing is to replace.
- A model that looks moved, and a model that several old files take.
- A resource that declares no ability and has no policy.
- A second process that could not be read.

`generate` exits 0 on several things that are an open door or a broken policy. For a CI job, use `php artisan fin-protector:check` as the gate: it exits 1 on them ([Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#in-ci)).

A dry run exits 0, whatever a real run would do with the same policies and rows. Two things come before it: a prohibited command exits 1 unless the run is a `--rows` run, and a wrong name, `--force` with no name or `--rows` with `--force` exits 2.

One case is outside these codes: where PHP itself stops with a fatal error while it loads a policy of yours (one that uses a trait that does not exist, say), the command ends with PHP's message and PHP's exit code, 255, with or without `--dry-run`, and no file is changed. A run with `--rows` loads no policy and is not stopped.

## What it does not do yet

The command creates, and never deletes or renames. A permission row whose key is gone stays, and so does a call in the provider whose model or policy is gone. `php artisan fin-protector:check` reports two of these: a row nothing declares, as a note, and a call whose policy class is gone, as an error.
