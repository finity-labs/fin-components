<?php

use Composer\Autoload\ClassLoader;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\AccessTestCase;
use FinityLabs\FinProtector\Tests\EditorTestCase;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\OneGuardTestCase;
use FinityLabs\FinProtector\Tests\OptionsTestCase;
use FinityLabs\FinProtector\Tests\RolesTestCase;
use FinityLabs\FinProtector\Tests\SelectTestCase;
use FinityLabs\FinProtector\Tests\TeamsTestCase;
use FinityLabs\FinProtector\Tests\TenancyTestCase;
use FinityLabs\FinProtector\Tests\TestCase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(TestCase::class)->in('Unit', 'Feature/*.php', 'Feature/Registry');
uses(EditorTestCase::class)->in('Feature/Editor', 'Feature/Roles/*.php');
uses(AccessTestCase::class)->in('Feature/Roles/Access');
uses(RolesTestCase::class)->in('Feature/Roles/Screen');
uses(OneGuardTestCase::class)->in('Feature/Roles/OneGuard');
uses(OptionsTestCase::class)->in('Feature/Roles/Options');
uses(SelectTestCase::class)->in('Feature/Roles/Select');
uses(TeamsTestCase::class)->in('Feature/Roles/Teams');
uses(TenancyTestCase::class)->in('Feature/Roles/Tenancy');

/*
 * tests/Fixtures/packages stands in for a second vendor directory. Composer
 * keeps every registered loader by its vendor directory, so its own map now
 * says that the classes under Acme\Audit belong to the package acme/audit.
 * An optimized autoload dump prints a PSR-4 notice for each of these classes
 * and leaves them out of its class map. They still load through this loader.
 */
$fixturePackages = new ClassLoader(__DIR__.'/Fixtures/packages');
$fixturePackages->addPsr4('Acme\\Audit\\', __DIR__.'/Fixtures/packages/acme/audit/src');
$fixturePackages->register();

/**
 * One discovery run over the test panels, with whatever the test put in the
 * config and on the panels before calling.
 */
function finProtectorDiscover(): DiscoveryResult
{
    return app(PanelDiscovery::class)->discover();
}

/**
 * The entry of one class on one panel, or null when discovery did not list
 * it there.
 */
function finProtectorEntity(DiscoveryResult $result, string $class, string $panel): ?Entity
{
    foreach ($result->entities as $entity) {
        if ($entity->class === $class && $entity->panel === $panel) {
            return $entity;
        }
    }

    return null;
}

/**
 * The findings about one subject as [type, details, panel] rows, in the
 * order they were recorded.
 *
 * @return list<array{0: FindingType, 1: array<string, mixed>, 2: string|null}>
 */
function finProtectorFindings(DiscoveryResult $result, string $subject): array
{
    $rows = [];

    foreach ($result->findings as $finding) {
        if ($finding->subject === $subject) {
            $rows[] = [$finding->type, $finding->details, $finding->panel];
        }
    }

    return $rows;
}

/**
 * The registry's entry for one class on one panel, or null.
 */
function finProtectorEntry(string $class, string $panel): ?EntityEntry
{
    foreach (FinProtector::entities() as $entry) {
        if ($entry->entity->class === $class && $entry->entity->panel === $panel) {
            return $entry;
        }
    }

    return null;
}

/**
 * The registry's findings about one subject as [type, details, panel] rows.
 *
 * @return list<array{0: FindingType, 1: array<string, mixed>, 2: string|null}>
 */
function finProtectorRegistryFindings(string $subject): array
{
    $rows = [];

    foreach (FinProtector::findings() as $finding) {
        if ($finding->subject === $subject) {
            $rows[] = [$finding->type, $finding->details, $finding->panel];
        }
    }

    return $rows;
}

/**
 * The tree's wire:key in a page.
 */
function finProtectorTreeKey(string $html): string
{
    preg_match('/<div[^>]*data-fin-protector-tree[^>]*>/s', $html, $tag);
    preg_match('/wire:key="([^"]+)"/', $tag[0] ?? '', $key);

    return $key[1] ?? '';
}

/**
 * What one of the page's templates holds, by its name, or an empty string
 * where the page has no such template. Without the comments Livewire marks
 * a Blade condition with.
 */
function finProtectorTemplate(string $html, string $name): string
{
    preg_match('/<template x-ref="'.preg_quote($name, '/').'">(.*?)<\/template>/s', $html, $template);

    return (string) preg_replace('/<!--.*?-->/s', '', $template[1] ?? '');
}

/**
 * The tree's partial drawn by itself over the edit page's tree, as the field
 * or the entry hands it over.
 */
function finProtectorDrawnTree(Role $role, TreeLayout $layout, bool $compact, bool $isReadOnly): string
{
    $field = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->instance()->form->getFlatFields()['permissions'];

    return view('fin-protector::partials.permission-tree', [
        'tree' => $field->getTree(),
        'collisions' => [],
        'findings' => [],
        'isShowingDeclarationMistakes' => false,
        'unlisted' => [],
        'fieldLabel' => 'Permissions',
        'state' => '[]',
        'isDisabled' => $isReadOnly,
        'isReadOnly' => $isReadOnly,
        'openUpTo' => 500,
        'openTab' => 0,
        'layout' => $layout,
        'compact' => $compact,
        'key' => 'drawn',
    ])->render();
}

/**
 * The words of one class attribute.
 *
 * @return list<string>
 */
function finProtectorClassWords(string $classes): array
{
    return preg_split('/\s+/', trim($classes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}
