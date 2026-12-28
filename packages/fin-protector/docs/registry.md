# The registry

What Protector knows, read from code: every permission key, the classes that offer them, the mistakes it found and the keys claimed more than once. The `FinProtector` facade is the way in.

## The facade

```php
use FinityLabs\FinProtector\Facades\FinProtector;

FinProtector::keys();                      // every key: ['post.viewAny', 'post.view', ...]
FinProtector::permissions();               // one Permission per key, by key
FinProtector::find('post.publish');        // one Permission, or null
FinProtector::entities();                  // one EntityEntry per class per panel
FinProtector::findings();                  // the mistakes found while reading
FinProtector::collisions();                // permissions claimed by more than one source
FinProtector::forget();                    // drop what was built
```

| Method | Returns |
|---|---|
| `keys()` | `list<string>`, every key, for a seeder |
| `permissions()` | `array<string, Permission>`, one entry per key |
| `find(string $key)` | `?Permission` |
| `entities()` | `list<EntityEntry>`, one class on one panel each, for a screen of your own |
| `findings()` | `list<Finding>` |
| `collisions()` | `list<Collision>` |
| `forget()` | `void` |

The classes are in `FinityLabs\FinProtector\Data` and the enums in `FinityLabs\FinProtector\Enums`. Their properties are public and read only.

## What a permission holds

A `Permission` is unique by key: what a seeder creates and a check looks up. Two resources on one model, or one class on two panels, offer the same permission, so its `panels` and `sources` are lists.

| Property | What it is |
|---|---|
| `key` | the key |
| `ability` | the ability, `null` for a custom permission |
| `label` | the ability's label, or the custom permission's |
| `entityLabel` | the label of the first class that offers it |
| `group`, `description` | as the editor shows them |
| `model` | the model, for a resource's ability |
| `panels` | the panel ids it is offered on |
| `sources` | the classes that offer it, or `plugin:<id>` and `config` for a custom permission |
| `policyState` | a `PolicyState`: `None`, `Policy` or `Custom` |
| `collidesWith` | what else claims it, empty when nothing does |
| `abilityNameCollisions` | the collisions it is part of over a key that is an ability's name |

Labels, groups and descriptions are in the language of the request that built the registry.

## Entities

An `EntityEntry` is one class on one panel as the registry describes it:

- `entity`: the `Entity` that discovery found: `type` (`EntityType::Resource`, `Page` or `Widget`), `class`, `panel`, `abilities`, `model`, `package` (the Composer name without its vendor, `null` for the app's own), for a widget the `resources` and, from 0.2.0, the `pages` of that panel that show it, and what was declared;
- `label`, `group`, `description`;
- `keys`: ability => key, for every ability it offers, in its order;
- `abilityLabels`: ability => label;
- `policy`: for a resource, a `PolicyReport` with `state`, the `policy` class, the `gaps` by ability (`PolicyGap::MissingMethod` or `KeyNotNamed`), and `hasBefore`;
- `access`, from 0.2.0: for a page or a widget, an `AccessReport` on the check Filament asks: its `state` (`AccessState::Checked`, `OwnRule`, `TraitReplaced` or `Open`), `usesTrait`, the `method` and the `class` that writes it. `null` for a resource, and where the source can't be read;
- `collisions`, `abilityNameCollisions`;
- `refused`: ability => why it has no key (the answer was empty, or made only of digits). The editor draws such a box disabled.

## Findings

A finding is one mistake found while reading the panels, the classes and the config. Nothing is thrown: a mistake costs only the field or the entry it is in.

A `Finding` has `type`, `subject` (a class name, a plugin id or a config key), `details` (an array) and `panel` (`null` for a mistake that belongs to no panel). Its `type` is a `FindingType`:

| Type | Its value | For example |
|---|---|---|
| `UnknownArgument` | `unknown-argument` | an attribute argument or a config name the package does not read |
| `RepeatedAttribute` | `repeated-attribute` | `#[Permissions]` twice on one class |
| `UnreadableAttribute` | `unreadable-attribute` | an attribute whose arguments throw |
| `MethodNotCallable` | `method-not-callable` | a `getPermission…()` method that is not public and static, or takes arguments |
| `MethodFailed` | `method-failed` | a `getPermission…()` method that throws |
| `InvalidValue` | `invalid-value` | a value of the wrong type or shape, in a declaration or in the config |
| `UnknownAbility` | `unknown-ability` | `only`, `except` or `keys` naming an ability the class does not have |
| `IneffectiveField` | `ineffective-field` | `only` or `except` on a page or a widget |
| `MisplacedDeclaration` | `misplaced-declaration` | a declaration on a resource's own page |
| `ModelNotFound` | `model-not-found` | a resource whose model class does not exist |
| `ClassFailed` | `class-failed` | a class that does not load, a method of a class or of a resolver that throws, a page's or a widget's own check whose source can't be read, or a page that can't name its widgets without a record or a user |
| `PluginFailed` | `plugin-failed` | a plugin's `getCustomPermissions()` that throws, does not return an array, or returns an entry the package cannot read |
| `UnmatchedConfigEntry` | `unmatched-config-entry` | an `exclude`, `exclude_panels` or `overrides` entry that matches nothing |
| `UnsafeKey` | `unsafe-key` | a key Spatie cannot take safely: empty, made only of digits, or holding a separator or a wildcard |
| `ResolverFailed` | `resolver-failed` | a resolver class in the config that cannot be used |

With `app.debug` on, the role editor shows the findings in a box above the tree. `php artisan fin-protector:check` lists the findings and the collisions on the console, under these values ([Checking](https://github.com/finity-labs/fin-protector/blob/main/docs/checking.md#what-it-finds)). Your own test can keep them at zero:

```php
use FinityLabs\FinProtector\Facades\FinProtector;

it('declares its permissions without mistakes', function () {
    expect(FinProtector::findings())->toBe([]);
});
```

## Collisions

A `Collision` is one permission claimed by more than one source. Every source keeps its key; each is told who else claims it. A collision's `type` is a `CollisionType`:

- `SameKey` (`same-key`): two different sources built or declared the same key. They are one permission: ticking one ticks the other.
- `CaseOnly` (`case-only`): two keys differ only in case. A database that compares names without case keeps them as one row, so the editor lets nobody tick them.
- `AbilityName` (`ability-name`): a key is also the name of an ability. Spatie answers a Gate check with the permission of the same name, so whoever holds it passes that ability's policy check on every model that has the ability, whatever the policy says.

A collision has `keys`, `sources` (a class name, `plugin:<id>` or `config`) and, for `AbilityName`, the `models` that offer the ability. For a resource's keys the class a collision names is the resource's model, where a `Permission`'s `sources` names the resource. The editor shows collisions with debug on or off; giving a source a key of its own, with `key` or `keys`, settles one.

## When it is built

The registry is built on its first read in a request or a job, and kept until that ends. It is built per language. A test or a command that changes the config or the panels between two reads in one process needs `FinProtector::forget()` before the second.

## A seeder

The editor creates a permission row when a box is ticked and saved. To have every row before anyone ticks one, on a deploy or for a role given permissions in code, run the command that creates them:

```bash
php artisan fin-protector:generate --rows
```

It creates the missing rows on the guard of every panel and nothing else ([Generating policies](https://github.com/finity-labs/fin-protector/blob/main/docs/generating-policies.md#permission-rows)).

A test that wants the rows without a command can loop over the keys:

```php
use FinityLabs\FinProtector\Facades\FinProtector;
use Spatie\Permission\Models\Permission;

foreach (FinProtector::keys() as $key) {
    Permission::findOrCreate($key, 'web');
}
```

Use each panel's guard where the app has more than one. `findOrCreate()` throws where a row is stored in another spelling of the key and the database takes the two for one name. The command names such a row and creates the others. The first admin's seeder is in [Installation](https://github.com/finity-labs/fin-protector/blob/main/docs/installation.md#the-first-admin).
