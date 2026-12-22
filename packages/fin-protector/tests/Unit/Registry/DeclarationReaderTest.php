<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Data\Declaration;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Registry\DeclarationReader;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations as Declared;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

/**
 * @param  list<Finding>  $findings
 *
 * @return list<array{0: FindingType, 1: array<string, mixed>}>
 */
function finProtectorReaderFindings(array $findings): array
{
    return array_map(fn (Finding $finding): array => [$finding->type, $finding->details], $findings);
}

it('reads every field of the attribute', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\ByAttribute::class);

    expect($declaration)->toEqual(new Declaration(
        declared: true,
        add: ['publish' => 'Publish post'],
        except: ['delete'],
        group: 'Blog',
        label: 'Posts',
        description: 'Articles',
        key: 'post',
    ))
        ->and($declaration->only)->toBeNull()
        ->and($findings)->toBe([]);
});

it('gives the same declaration from the attribute and from the methods', function (): void {
    $reader = new DeclarationReader;

    [$fromAttribute, $attributeFindings] = $reader->fromClass(Declared\ByAttribute::class);
    [$fromMethods, $methodFindings] = $reader->fromClass(Declared\ByMethods::class);

    expect($fromMethods)->toEqual($fromAttribute)
        ->and($fromMethods->add)->toBe(['publish' => 'Publish post'])
        ->and($fromMethods->declared)->toBeTrue()
        ->and($attributeFindings)->toBe([])
        ->and($methodFindings)->toBe([]);
});

it('lets the method win field by field and keeps the rest from the attribute', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\AttributeAndMethods::class);

    expect($declaration->add)->toBe(['export' => 'Export'])
        ->and($declaration->group)->toBe('From method')
        ->and($declaration->label)->toBe('From attribute')
        ->and($findings)->toBe([]);
});

it('does not fall back to the attribute when the method returns null', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\NullFromMethod::class);

    expect($declaration->group)->toBeNull()
        ->and($declaration->label)->toBe('From attribute')
        ->and($declaration->declared)->toBeTrue()
        ->and($findings)->toBe([]);
});

it('maps positional arguments through the constructor order and gives add as ability => label', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\PositionalArguments::class);

    expect($declaration)->toEqual(new Declaration(
        declared: true,
        add: ['publish' => null, 'export' => 'Export posts'],
        only: ['viewAny', 'view', 'update'],
        except: ['update'],
        group: 'Blog',
        key: 'post',
    ))
        ->and($findings)->toBe([]);
});

it('counts a bare attribute as a declaration', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\BareAttribute::class);

    expect($declaration)->toEqual(new Declaration(declared: true))
        ->and($findings)->toBe([]);
});

it('reads nothing from a class that declares nothing', function (string $class): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass($class);

    expect($declaration)->toEqual(new Declaration)
        ->and($declaration->declared)->toBeFalse()
        ->and($findings)->toBe([]);
})->with([
    'a plain resource' => [ThingResource::class],
    'a class with some other getPermission method' => [Declared\OtherPermissionMethod::class],
]);

it('reads the nearest attribute up the parent chain, whole', function (): void {
    $reader = new DeclarationReader;

    [$inherits] = $reader->fromClass(Declared\InheritsDeclaration::class);
    [$replaces] = $reader->fromClass(Declared\ReplacesDeclaration::class);

    expect($inherits)->toEqual($reader->fromClass(Declared\ByAttribute::class)[0])
        ->and($replaces)->toEqual(new Declaration(declared: true, group: 'Own'))
        ->and($replaces->add)->toBeNull();
});

it('skips and records an argument this version does not know', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\UnknownArgument::class);

    expect($declaration)->toEqual(new Declaration(declared: true, add: ['publish' => null], group: 'Blog'))
        ->and(finProtectorReaderFindings($findings))->toBe([
            [FindingType::UnknownArgument, ['layer' => 'class', 'argument' => 'future']],
        ])
        ->and($findings[0]->subject)->toBe(Declared\UnknownArgument::class);
});

it('reads the first of a repeated attribute and records the repeat', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\Repeated::class);

    expect($declaration)->toEqual(new Declaration(declared: true, add: ['publish' => null]))
        ->and(finProtectorReaderFindings($findings))->toBe([
            [FindingType::RepeatedAttribute, ['on' => Declared\Repeated::class]],
        ]);
});

it('drops and records a value of the wrong type and keeps the rest', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\WrongTypes::class);

    expect($declaration)->toEqual(new Declaration(declared: true, only: ['viewAny']))
        ->and(finProtectorReaderFindings($findings))->toBe([
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'add', 'expected' => 'array']],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'group', 'expected' => 'string']],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'only', 'expected' => 'list of abilities']],
        ]);
});

it('counts a class as declaring when its attribute cannot be read', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\UnreadableArgument::class);

    expect($declaration)->toEqual(new Declaration(declared: true))
        ->and($findings)->toHaveCount(1)
        ->and($findings[0]->type)->toBe(FindingType::UnreadableAttribute)
        ->and($findings[0]->details['on'])->toBe(Declared\UnreadableArgument::class)
        ->and($findings[0]->details['message'])->toContain('Labels');
});

it('records a method it cannot call, or that throws, and keeps going', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\BadMethods::class);

    expect($declaration)->toEqual(new Declaration(declared: true))
        ->and(finProtectorReaderFindings($findings))->toBe([
            [FindingType::MethodFailed, ['method' => 'getPermissionAdd', 'message' => 'boom']],
            [FindingType::MethodNotCallable, ['method' => 'getPermissionGroup', 'reason' => 'not static']],
            [FindingType::MethodNotCallable, ['method' => 'getPermissionLabel', 'reason' => 'not public']],
            [FindingType::MethodNotCallable, ['method' => 'getPermissionKey', 'reason' => 'requires parameters']],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'only', 'expected' => 'array']],
        ]);
});

it('records an abstract method and still counts the class as declaring', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass(Declared\AbstractMethod::class);

    expect($declaration)->toEqual(new Declaration(declared: true))
        ->and(finProtectorReaderFindings($findings))->toBe([
            [FindingType::MethodNotCallable, ['method' => 'getPermissionGroup', 'reason' => 'abstract']],
        ]);
});

it('drops and records an ability named only with digits, from the attribute, the method and the config alike', function (): void {
    $reader = new DeclarationReader;
    $twice = fn (string $layer): array => array_fill(0, 2, [FindingType::InvalidValue, ['layer' => $layer, 'field' => 'add', 'expected' => 'ability or ability => label']]);

    [$fromAttribute, $attributeFindings] = $reader->fromClass(Declared\DigitAbilities::class);
    [$fromMethod, $methodFindings] = $reader->fromClass(Declared\DigitAbilitiesByMethod::class);
    [$fromConfig, $configFindings] = $reader->fromOverride(ThingResource::class, ['add' => ['123', '007', 'publish']]);

    expect($fromAttribute->add)->toBe(['publish' => null])
        ->and($fromMethod->add)->toBe(['publish' => null])
        ->and($fromConfig->add)->toBe(['publish' => null])
        ->and(finProtectorReaderFindings($attributeFindings))->toBe($twice('class'))
        ->and(finProtectorReaderFindings($methodFindings))->toBe($twice('class'))
        ->and(finProtectorReaderFindings($configFindings))->toBe($twice('config'));
});

it('drops and records an ability made only of blanks as it does an empty one, and a key made only of blanks, from the attribute, the methods and the config alike', function (): void {
    $reader = new DeclarationReader;
    $all = fn (string $layer): array => [
        [FindingType::InvalidValue, ['layer' => $layer, 'field' => 'add', 'expected' => 'ability or ability => label']],
        [FindingType::InvalidValue, ['layer' => $layer, 'field' => 'only', 'expected' => 'list of abilities']],
        [FindingType::InvalidValue, ['layer' => $layer, 'field' => 'keys', 'expected' => 'ability => key']],
        [FindingType::InvalidValue, ['layer' => $layer, 'field' => 'keys', 'expected' => 'ability => key']],
    ];

    [$fromAttribute, $attributeFindings] = $reader->fromClass(Declared\BlankAbilities::class);
    [$fromMethod, $methodFindings] = $reader->fromClass(Declared\BlankAbilitiesByMethod::class);
    [$fromConfig, $configFindings] = $reader->fromOverride(ThingResource::class, ['add' => [' ', 'publish'], 'only' => ["\t", 'viewAny'], 'keys' => ['  ' => 'thing.blank', 'viewAny' => ' ']]);

    foreach ([$fromAttribute, $fromMethod, $fromConfig] as $declaration) {
        expect($declaration->add)->toBe(['publish' => null])
            ->and($declaration->only)->toBe(['viewAny'])
            ->and($declaration->keys)->toBe([]);
    }

    expect(finProtectorReaderFindings($attributeFindings))->toEqualCanonicalizing($all('class'))
        ->and(finProtectorReaderFindings($methodFindings))->toEqualCanonicalizing($all('class'))
        ->and(finProtectorReaderFindings($configFindings))->toEqualCanonicalizing($all('config'));
});

it('drops and records a pinned key that is empty or made only of blanks, from the attribute, the method and the config alike, and keeps the other fields', function (string $blank): void {
    $reader = new DeclarationReader;
    $one = fn (string $layer): array => [[FindingType::InvalidValue, ['layer' => $layer, 'field' => 'key', 'expected' => 'a key that is not blank']]];

    [$fromAttribute, $attributeFindings] = $reader->fromClass(Declared\BlankKey::class);
    [$fromMethod, $methodFindings] = $reader->fromClass(Declared\BlankKeyByMethod::class);
    [$fromConfig, $configFindings] = $reader->fromOverride(ThingResource::class, ['key' => $blank, 'label' => 'Things']);

    foreach ([$fromAttribute, $fromMethod, $fromConfig] as $declaration) {
        expect($declaration->key)->toBeNull()
            ->and($declaration->label)->toBe('Things');
    }

    expect(finProtectorReaderFindings($attributeFindings))->toBe($one('class'))
        ->and(finProtectorReaderFindings($methodFindings))->toBe($one('class'))
        ->and(finProtectorReaderFindings($configFindings))->toBe($one('config'));
})->with(['', ' ', "\t\n"]);

it('reports a blank ability in except, and one with a label, the way it reports an empty one', function (string $blank): void {
    [$declaration, $findings] = (new DeclarationReader)->fromOverride(ThingResource::class, ['add' => [$blank => 'Nothing', 'publish' => 'Publish'], 'except' => [$blank, 'delete']]);

    expect($declaration->add)->toBe(['publish' => 'Publish'])
        ->and($declaration->except)->toBe(['delete'])
        ->and(finProtectorReaderFindings($findings))->toEqualCanonicalizing([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'add', 'expected' => 'ability or ability => label']],
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'except', 'expected' => 'list of abilities']],
        ]);
})->with(['empty' => [''], 'one space' => [' '], 'a tab and a line end' => ["\t\n"]]);

it('drops and records an ability that PHP would keep as a negative number, like one named only with digits', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromOverride(ThingResource::class, ['add' => ['-5', 'publish']]);

    expect($declaration->add)->toBe(['publish' => null])
        ->and(finProtectorReaderFindings($findings))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'add', 'expected' => 'ability or ability => label']],
        ]);
});

it('cannot tell a label under a key made only of digits from a list entry, and reads the label as the ability', function (): void {
    // PHP hands over ['123' => 'Export'] as [123 => 'Export'], which is also what a list looks like.
    [$declaration, $findings] = (new DeclarationReader)->fromOverride(ThingResource::class, ['add' => ['123' => 'Export']]);

    expect($declaration->add)->toBe(['Export' => null])
        ->and($findings)->toBe([]);
});

it('reads an overrides entry through the same checks as a class', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromOverride(ThingResource::class, [
        'add' => ['purge', 'export' => 'Export'],
        'except' => ['deleteAny'],
        'group' => 'Content',
        'label' => 'Media library',
        'description' => 'Every file',
        'key' => 'media',
    ]);

    expect($declaration)->toEqual(new Declaration(
        declared: true,
        add: ['purge' => null, 'export' => 'Export'],
        except: ['deleteAny'],
        group: 'Content',
        label: 'Media library',
        description: 'Every file',
        key: 'media',
    ))
        ->and($findings)->toBe([]);
});

it('counts an overrides entry as a declaration even when it holds only a label', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromOverride(ThingResource::class, ['label' => 'Audit log']);

    expect($declaration)->toEqual(new Declaration(declared: true, label: 'Audit log'))
        ->and($findings)->toBe([]);
});

it('records a broken overrides entry and reads what it can', function (): void {
    $reader = new DeclarationReader;

    [$notAnArray, $first] = $reader->fromOverride(ThingResource::class, 'Content');
    [$mixed, $second] = $reader->fromOverride(ThingResource::class, [
        'colour' => 'red',
        'group' => ['Content'],
        'except' => ['deleteAny', 7],
        'label' => 'Things',
    ]);

    expect($notAnArray)->toEqual(new Declaration(declared: true))
        ->and(finProtectorReaderFindings($first))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => null, 'expected' => 'array']],
        ])
        ->and($mixed)->toEqual(new Declaration(declared: true, except: ['deleteAny'], label: 'Things'))
        ->and(finProtectorReaderFindings($second))->toBe([
            [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'colour']],
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'group', 'expected' => 'string']],
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'except', 'expected' => 'list of abilities']],
        ]);
});

it('starts each read with no findings left over from the one before', function (): void {
    $reader = new DeclarationReader;

    [, $bad] = $reader->fromClass(Declared\BadMethods::class);
    [, $good] = $reader->fromClass(Declared\ByAttribute::class);

    expect($bad)->toHaveCount(5)
        ->and($good)->toBe([]);
});
