# Generating policies

`php artisan fin-protector:generate` writes a policy for every model that has a Filament resource, and adds the methods an existing policy lacks. Each method asks for the permission key the role editor offers for that ability. The command is there from 0.2.0.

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

What a run never does:

- It writes nothing under `vendor`, and nothing outside the project.
- It creates no permission row.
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

Laravel does not find a policy under `Policies/Vendor` by itself. The policy of a package's model is written and not in force until your app registers it, in a service provider's `boot()`:

```php
use App\Policies\Vendor\LaravelPermission\RolePolicy;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

Gate::policy(Role::class, RolePolicy::class);
```

Until then every run says so on that policy's line, which ends `register it with Gate::policy()`, and counts the model as one to look at. Such a run still exits 0.

The line that creates such a policy also says `a policy that only a panel registers is not seen from the console`. A policy that a panel's plugin registers when the panel boots is not there for a command, so check whether the model has one before you register the new file.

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

### The role model

While `registerRolePolicy()` is on for a panel ([Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#who-may-open-the-roles-screen)), the run writes nothing for the role model:

- With no role policy of your own in force, its line is `Skipped` with `the shipped role policy decides (registerRolePolicy)`.
- With your own role policy in force, the line names that class and the methods it lacks, as in `registerRolePolicy() is on, and App\Policies\RolePolicy is in force; it lacks replicate`. The file is left alone.

With the option off on every panel, the role model is a package's model like any other.

### A policy file Laravel does not use

A policy file can sit at the model's place and not be in force: Laravel gives another policy for the model, or none. The run reads such a file as text and does not load its class. It still adds what is missing there, and says on every run that the policy is not in force.

One case is refused. Where the class extends another or uses a trait, and its own text lacks a declared method, the run cannot tell whether the method is inherited. It adds nothing, says why, and exits 1. Once the policy is in force, a run counts what the class inherits as there.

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

## The options

### `--dry-run`

```bash
php artisan fin-protector:generate --dry-run
```

It prints what a run would do, in `Would create`, `Would add` and `Would replace` lines, and writes nothing. It starts no second process.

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

## What a run prints

A run prints one line per model that has something to say, then its closing lines. The first word of a line says what happened:

| First word | What it means |
|---|---|
| `Created` | A new policy file was written. The line gives the number of methods. |
| `Added` | Methods were added to an existing file. The line names them. |
| `Replaced` | Under `--force`, methods were replaced. The line names them. |
| `Kept` | Nothing was written. The line is shown only with `-v`, unless it has something to say. |
| `Skipped` | Nothing could or may be written. The line says why. |
| `Would create`, `Would add`, `Would replace` | A dry run's words for the first three. |
| `Missing` | In production, a write that is due was not made. |
| `Looks moved` | A model has no policy, and a policy file elsewhere in your app looks like its policy from before a move. |

After the first word comes the file, from the project root, or the model's class where no file of your app is concerned. What the run has to say follows the detail, joined by semicolons. Laravel fills the space between the two with dots. A line wider than the terminal has two blanks there.

A `Looks moved` line stands above the model's own line and names the old file. The run still writes the new policy at the model's place and leaves the old file as it is. Move your rules over by hand.

`-v` also lists the policies that are kept with nothing to say and, after a write, each written policy that Laravel has in force, with its class.

The last line is the count. Its numbers add up to the number of models. "To look at" counts the models whose line says more than what was done, and is left out when there are none.

A first run, in an app with five resources of its own and the Roles screen:

```text
  Created app/Policies/Blog/ArticlePolicy.php ...................... 6 methods
  Added app/Policies/CommentPolicy.php ..... create, update, delete, deleteAny
  Created app/Shop/Policies/OrderPolicy.php ........................ 7 methods
  Created app/Policies/PostPolicy.php .............................. 6 methods
  Created app/Policies/UserPolicy.php .............................. 6 methods
  Created app/Policies/Vendor/LaravelPermission/RolePolicy.php  6 methods; a policy that only a panel registers is not seen from the console
  Not in force app/Policies/Vendor/LaravelPermission/RolePolicy.php  Laravel gives no policy for Spatie\Permission\Models\Role: register it with Gate::policy()

  Laravel resolves the written policy for 5 of 6 models.
  6 models: 5 created, 1 added to, 0 replaced, 0 kept, 0 skipped. 1 to look at.
```

The next run in the same app:

```text
  Kept app/Policies/Vendor/LaravelPermission/RolePolicy.php  not in force: Laravel gives no policy for Spatie\Permission\Models\Role: register it with Gate::policy()

  Nothing to generate.
  6 models: 0 created, 0 added to, 0 replaced, 6 kept, 0 skipped. 1 to look at.
```

## After the write

The process that wrote a policy cannot ask Laravel about it: it looked for the class before the file was there, and it gets the same answer again. So after a run that wrote a file, the command starts your app's `artisan` once more, in a second PHP process, and asks it which policy Laravel gives for each model. A dry run and a run that wrote nothing start no such process.

The run then says in one sentence how that went: `Laravel resolves the written policy for 5 of 6 models.` A written file gets a line of its own only where something is open:

| Line | What it means | What to do |
|---|---|---|
| `Not in force` | Laravel gives no policy for the model, gives another class, or loads the class from another file. The line says which. | For a package's model, register the policy ([above](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#a-packages-model)). Where the line ends `run composer dump-autoload`, do that. The exit code is not changed. |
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

In production the command writes no file. Each write that is due is a `Missing` line, the run says `Production: nothing was written.`, and it exits 1:

```text
  Missing app/Policies/PostPolicy.php ... not created in production: 6 methods

  Production: nothing was written.
  6 models: 1 missing, 5 kept, 0 skipped.
```

A deploy script can tell from the exit code that policies are missing. Where nothing is due, the run exits 0. `--dry-run` works in production as anywhere. Generate in development and commit the files.

To switch the command off, prohibit it in a service provider's `boot()`:

```php
use FinityLabs\FinProtector\Commands\GenerateCommand;

GenerateCommand::prohibit($this->app->isProduction());
```

A prohibited command prints Laravel's own warning, writes nothing and exits 1, with any option.

## Exit codes

| Code | What it means |
|---|---|
| 0 | Everything that was due is written, or nothing was due. A run that only reports exits 0 too. |
| 1 | A file or a method the run had to write was not written, or the command is prohibited. |
| 2 | The run could not start. Nothing is written. |

What ends in 2: `--force` with no name, a name that matches nothing, a name that fits more than one model.

What ends in 1:

- The command is prohibited.
- In production, a write is due.
- An existing policy does not parse while methods are due.
- Laravel cannot make the policy it has for a model. The line says `its policy could not be made:` with what PHP said.
- The file or its folder is not writable.
- The file changed while the run was at work.
- The edited text does not pass PHP's lint.
- A policy file at the model's place is not in force, extends a class or uses a trait, and lacks a method.
- `--force` meets a method that overrides a parent's or implements an interface's.
- Two models would write one file.
- An ability has two keys, no key, or a name that cannot be a method.
- A written file does not load, or Laravel cannot call a method the run wrote.
- A resource's model class does not exist.

What is reported and still ends in 0:

- A written policy that is not in force. The run wrote what it could. Bringing the policy into force is a step of yours: a line in your provider, or `composer dump-autoload`.
- A package's policy that lacks methods, a parent's policy, a shared policy, and the role model's skip.
- A method that does not name its key, a method for an ability no resource declares, a method that is not public.
- `--force` where nothing is to replace.
- A model that looks moved.
- A second process that could not be read.

A dry run exits 0, whatever a real run would do with the same policies. Two things come before it: a prohibited command exits 1, and a wrong name or `--force` with no name exits 2.

One case is outside these codes: where PHP itself stops with a fatal error while it loads a policy of yours (one that uses a trait that does not exist, say), the command ends with PHP's message and PHP's exit code, 255, with or without `--dry-run`, and no file is changed.

## What it does not do yet

The command writes policy files and nothing else. It creates no permission rows, and it does not bring a package model's policy into force for you. Both are planned for 0.2.0.
