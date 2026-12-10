<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations as Declared;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\ListPosts;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;

/**
 * None of these classes is on a standing panel. Each test puts the ones it
 * needs on the staff panel, and the next test starts from the providers
 * again.
 */
it('lists a class with a broken declaration, with what could be read and its findings', function (string $class, array $abilities, ?string $group, array $findingTypes): void {
    Filament::getPanel('staff')->resources([$class]);

    $result = finProtectorDiscover();
    $entity = finProtectorEntity($result, $class, 'staff');
    $findings = finProtectorFindings($result, $class);

    expect($entity)->not->toBeNull()
        ->and($entity->abilities)->toBe($abilities)
        ->and($entity->group)->toBe($group)
        ->and($entity->declaredOnClass)->toBeTrue()
        ->and(array_column($findings, 0))->toBe($findingTypes)
        ->and(array_unique(array_column($findings, 2)))->toBe(['staff']);
})->with([
    'an unknown argument' => [Declared\UnknownArgument::class, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'publish'], 'Blog', [FindingType::UnknownArgument]],
    'the attribute twice' => [Declared\Repeated::class, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'publish'], null, [FindingType::RepeatedAttribute]],
    'values of the wrong type' => [Declared\WrongTypes::class, ['viewAny'], null, [FindingType::InvalidValue, FindingType::InvalidValue, FindingType::InvalidValue]],
    'an argument PHP cannot evaluate' => [Declared\UnreadableArgument::class, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'], null, [FindingType::UnreadableAttribute]],
    'methods that cannot be called' => [Declared\BadMethods::class, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'], null, [FindingType::MethodFailed, FindingType::MethodNotCallable, FindingType::MethodNotCallable, FindingType::MethodNotCallable, FindingType::InvalidValue]],
]);

it('records an ability in only or except that the class does not have', function (): void {
    Filament::getPanel('staff')->resources([Declared\UnknownAbilities::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, Declared\UnknownAbilities::class, 'staff')->abilities)->toBe(['viewAny'])
        ->and(finProtectorFindings($result, Declared\UnknownAbilities::class))->toBe([
            [FindingType::UnknownAbility, ['layer' => 'class', 'field' => 'only', 'ability' => 'restore'], 'staff'],
            [FindingType::UnknownAbility, ['layer' => 'class', 'field' => 'except', 'ability' => 'publsh'], 'staff'],
        ]);
});

it('records only and except on a page, and still lists it with what it adds', function (): void {
    Filament::getPanel('staff')->pages([Declared\PageWithOnly::class]);

    $result = finProtectorDiscover();
    $page = finProtectorEntity($result, Declared\PageWithOnly::class, 'staff');

    expect($page->type)->toBe(EntityType::Page)
        ->and($page->abilities)->toBe(['view', 'save'])
        ->and(finProtectorFindings($result, Declared\PageWithOnly::class))->toBe([
            [FindingType::IneffectiveField, ['layer' => 'class', 'field' => 'only'], 'staff'],
            [FindingType::IneffectiveField, ['layer' => 'class', 'field' => 'except'], 'staff'],
        ]);
});

it('records a finding once for each panel the class is on', function (): void {
    Filament::getPanel('admin')->resources([Declared\UnknownArgument::class]);
    Filament::getPanel('staff')->resources([Declared\UnknownArgument::class]);

    expect(finProtectorFindings(finProtectorDiscover(), Declared\UnknownArgument::class))->toBe([
        [FindingType::UnknownArgument, ['layer' => 'class', 'argument' => 'future'], 'admin'],
        [FindingType::UnknownArgument, ['layer' => 'class', 'argument' => 'future'], 'staff'],
    ]);
});

it('lists a resource whose model class does not exist, with the default abilities', function (): void {
    Filament::getPanel('staff')->resources([Declared\MissingModel::class, Declared\UnsetModel::class]);

    $result = finProtectorDiscover();
    $missing = finProtectorEntity($result, Declared\MissingModel::class, 'staff');
    $unset = finProtectorEntity($result, Declared\UnsetModel::class, 'staff');
    $unsetFindings = finProtectorFindings($result, Declared\UnsetModel::class);

    expect($missing->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        ->and($missing->model)->toBeNull()
        ->and($missing->usesSoftDeletes)->toBeFalse()
        ->and(finProtectorFindings($result, Declared\MissingModel::class))->toBe([
            [FindingType::ModelNotFound, ['model' => 'Nowhere\\Models\\Ghost'], 'staff'],
        ])
        ->and($unset->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        ->and($unset->model)->toBeNull()
        ->and($unsetFindings)->toHaveCount(1)
        ->and($unsetFindings[0][0])->toBe(FindingType::ModelNotFound);
});

it('lists a resource whose getModel() throws, with the default abilities', function (): void {
    Filament::getPanel('staff')->resources([Declared\ThrowingModel::class]);

    $result = finProtectorDiscover();
    $entity = finProtectorEntity($result, Declared\ThrowingModel::class, 'staff');

    expect($entity)->not->toBeNull()
        ->and($entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        ->and($entity->model)->toBeNull()
        ->and(finProtectorFindings($result, Declared\ThrowingModel::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'getModel', 'message' => 'model failed'], 'staff'],
        ]);
});

it('lists a resource whose getPages() throws, and reads the rest of the panel', function (): void {
    Filament::getPanel('staff')->resources([Declared\ThrowingPages::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, Declared\ThrowingPages::class, 'staff')->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        ->and(finProtectorFindings($result, Declared\ThrowingPages::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'getPages', 'message' => 'pages failed'], 'staff'],
        ])
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff'))->not->toBeNull();
});

it('records a declaration on a resource page that a panel lists by itself', function (): void {
    Filament::getPanel('staff')->pages([PostAnalytics::class]);
    config()->set('fin-protector.exclude', [PostResource::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostAnalytics::class, 'staff'))->toBeNull()
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([
            [FindingType::MisplacedDeclaration, ['resource' => null], 'staff'],
        ]);
});

it('records an overrides entry that names a resource page as misplaced, not as unmatched', function (): void {
    config()->set('fin-protector.overrides', [ListPosts::class => ['label' => 'All posts']]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, ListPosts::class, 'admin'))->toBeNull()
        ->and(finProtectorFindings($result, ListPosts::class))->toBe([
            [FindingType::MisplacedDeclaration, ['resource' => PostResource::class], 'admin'],
            [FindingType::MisplacedDeclaration, ['resource' => PostResource::class], 'staff'],
        ]);
});
