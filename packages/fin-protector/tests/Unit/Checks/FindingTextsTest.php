<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\FindingTexts;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Support\Text;

/**
 * What a line says of each mistake the registry collects: what is wrong, and
 * what settles it. The details are the ones the registry gives at the places
 * that record the mistake.
 */

/**
 * The rules every sentence follows: one line, no full stop at its end, never
 * empty, and the way out not said twice.
 *
 * @param  array{text: string, wayOut: string}  $words
 */
function finProtectorExpectSentences(array $words): void
{
    foreach ($words as $sentence) {
        expect($sentence)->toBeString()->not->toBe('')
            ->and(Text::oneLine($sentence))->toBe($sentence)
            ->and($sentence)->not->toEndWith('.');
    }

    expect(array_keys($words))->toBe(['text', 'wayOut'])
        ->and($words['text'])->not->toContain($words['wayOut']);
}

it('has a text and a way out for every declaration mistake, also with no detail at all', function (): void {
    foreach (FindingType::cases() as $type) {
        finProtectorExpectSentences((new FindingTexts)->ofFinding(new Finding($type, 'Subject', [])));
    }
});

it('has a text and a way out for every collision', function (): void {
    foreach (CollisionType::cases() as $type) {
        finProtectorExpectSentences((new FindingTexts)->ofCollision(new Collision($type, ['a.key'], ['config'], [])));
    }
});

it('words :dataset', function (FindingType $type, array $details, string $text, string $wayOut): void {
    $words = (new FindingTexts)->ofFinding(new Finding($type, 'Subject', $details));

    expect($words)->toBe(['text' => $text, 'wayOut' => $wayOut]);

    finProtectorExpectSentences($words);
})->with([
    'an unknown argument on the attribute' => [FindingType::UnknownArgument, ['layer' => 'class', 'argument' => 'colour'], 'the attribute has an argument the package does not know, colour', 'remove it from the attribute'],
    'an unknown field in the config' => [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'colour'], 'its entry in config/fin-protector.php has a field the package does not know, colour', 'remove the field from config/fin-protector.php'],
    'an unknown field from a plugin' => [FindingType::UnknownArgument, ['layer' => 'plugin', 'plugin' => 'acme', 'argument' => 'colour'], 'the plugin acme hands over a field the package does not know, colour', 'remove the field from what the plugin hands over'],
    'a repeated attribute' => [FindingType::RepeatedAttribute, ['on' => 'App\\Base'], 'the attribute stands more than once on App\\Base', 'keep one attribute'],
    'an unreadable attribute' => [FindingType::UnreadableAttribute, ['on' => 'App\\Base', 'message' => 'Undefined constant'], 'the attribute on App\\Base could not be read: Undefined constant', 'correct the attribute\'s arguments'],
    'a method that is not static' => [FindingType::MethodNotCallable, ['method' => 'getPermissionKey', 'reason' => 'not static'], 'getPermissionKey() was not called, it is not static', 'make it a public static method that takes no argument'],
    'a method that takes an argument' => [FindingType::MethodNotCallable, ['method' => 'getPermissionKey', 'reason' => 'requires parameters'], 'getPermissionKey() was not called, it requires parameters', 'make it a public static method that takes no argument'],
    'a method that threw' => [FindingType::MethodFailed, ['method' => 'getPermissionKey', 'message' => 'no tenant'], 'getPermissionKey() threw: no tenant', 'correct the method'],
    'a wrong value on the class' => [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'key', 'expected' => 'string'], 'key in the attribute or from getPermissionKey(): expected string', 'correct the attribute or the method'],
    'a wrong value in the config' => [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'keys.format', 'expected' => 'a template'], 'keys.format in config/fin-protector.php: expected a template', 'correct config/fin-protector.php'],
    'an overrides entry that is no array' => [FindingType::InvalidValue, ['layer' => 'config', 'field' => null, 'expected' => 'array'], 'its overrides entry in config/fin-protector.php: expected array', 'correct config/fin-protector.php'],
    'a wrong value from a plugin' => [FindingType::InvalidValue, ['layer' => 'plugin', 'plugin' => 'acme', 'field' => 'label', 'expected' => 'string'], 'label from the plugin acme: expected string', 'correct what the plugin hands over'],
    'a wrong value from the discovery class' => [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'keys', 'expected' => 'string', 'given' => 'array', 'ability' => 'view'], 'keys from the discovery class: expected string, got array for view', 'correct the discovery class under resolvers in config/fin-protector.php'],
    'an unknown ability on the attribute' => [FindingType::UnknownAbility, ['layer' => 'class', 'field' => 'only', 'ability' => 'publish'], 'only names publish, which is not an ability of this class', 'remove it from only, or add the ability with add on the attribute'],
    'an unknown ability in the config' => [FindingType::UnknownAbility, ['layer' => 'config', 'field' => 'keys', 'ability' => 'publish'], 'keys names publish, which is not an ability of this class', 'remove it from keys, or add the ability with add in its overrides entry in config/fin-protector.php'],
    'a field with no effect on the attribute' => [FindingType::IneffectiveField, ['layer' => 'class', 'field' => 'only'], 'only does nothing here', 'remove only on the attribute, or getPermissionOnly()'],
    'a field with no effect in the config' => [FindingType::IneffectiveField, ['layer' => 'config', 'field' => 'except'], 'except does nothing here', 'remove except in its overrides entry in config/fin-protector.php'],
    'a declaration on a page of a known resource' => [FindingType::MisplacedDeclaration, ['resource' => 'App\\PostResource'], 'a declaration on a resource\'s page is not read (its resource is App\\PostResource)', 'move the declaration to the resource'],
    'a declaration on a page of no known resource' => [FindingType::MisplacedDeclaration, ['resource' => null], 'a declaration on a resource\'s page is not read', 'move the declaration to the resource'],
    'a model that does not exist' => [FindingType::ModelNotFound, ['model' => 'App\\Models\\Gone'], 'its model App\\Models\\Gone does not exist', 'correct the resource\'s model'],
    'a class that did not load' => [FindingType::ClassFailed, ['method' => null, 'message' => 'Class "Gone" not found'], 'the class could not be loaded and was not checked: Class "Gone" not found', 'mend the class'],
    'pages that could not be listed' => [FindingType::ClassFailed, ['method' => 'getPages', 'message' => 'boom'], 'getPages could not be asked, so not all its pages were checked: boom', 'mend getPages of the class'],
    'widgets that could not be listed' => [FindingType::ClassFailed, ['method' => 'getWidgets', 'message' => 'boom'], 'getWidgets could not be asked, so not all its widgets were checked: boom', 'mend getWidgets of the class'],
    'widgets above a page that could not be asked for' => [FindingType::ClassFailed, ['method' => 'getHeaderWidgets', 'message' => 'boom'], 'getHeaderWidgets could not be asked, so not all its widgets were checked: boom', 'let getHeaderWidgets answer without a record and a user, or accept the finding'],
    'widgets below a page that could not be asked for' => [FindingType::ClassFailed, ['method' => 'getFooterWidgets', 'message' => 'boom'], 'getFooterWidgets could not be asked, so not all its widgets were checked: boom', 'let getFooterWidgets answer without a record and a user, or accept the finding'],
    'a model that could not be asked for' => [FindingType::ClassFailed, ['method' => 'getModel', 'message' => 'boom'], 'getModel could not be asked, so its policy was not checked: boom', 'mend getModel of the class'],
    'a policy that could not be asked' => [FindingType::ClassFailed, ['method' => 'policy', 'message' => 'boom'], 'policy could not be asked: boom', 'mend the policy of its model'],
    'a label that could not be asked for' => [FindingType::ClassFailed, ['method' => 'label', 'message' => 'boom'], 'label could not be asked: boom', 'mend label of the class'],
    'the label of a custom key' => [FindingType::ClassFailed, ['method' => 'customLabel', 'message' => 'boom'], 'customLabel could not be asked: boom', 'mend customLabel of the label class under resolvers in config/fin-protector.php'],
    'a plugin whose method threw' => [FindingType::PluginFailed, ['reason' => 'threw', 'message' => 'boom'], 'the plugin\'s permissions could not be read, getCustomPermissions() threw: boom', 'correct what the plugin hands over'],
    'a plugin whose method cannot be called' => [FindingType::PluginFailed, ['reason' => 'not callable'], 'the plugin\'s permissions could not be read, getCustomPermissions() is not callable', 'correct what the plugin hands over'],
    'a plugin that hands over no array' => [FindingType::PluginFailed, ['reason' => 'did not return an array'], 'the plugin\'s permissions could not be read, getCustomPermissions() did not return an array', 'correct what the plugin hands over'],
    'a plugin\'s entry that is no permission' => [FindingType::PluginFailed, ['reason' => 'key is made only of digits', 'entry' => '42'], 'one of the plugin\'s permissions could not be read, key is made only of digits (42)', 'correct what the plugin hands over'],
    'a config entry that matches nothing' => [FindingType::UnmatchedConfigEntry, ['key' => 'exclude'], 'the entry under exclude in config/fin-protector.php matches nothing', 'remove the entry, or correct the name'],
    'an empty key' => [FindingType::UnsafeKey, ['reason' => 'empty', 'ability' => 'view'], 'the key of view came out empty, so it gets no row', 'pin a key with key: or keys: on the attribute, or under overrides in config/fin-protector.php'],
    'a key of digits' => [FindingType::UnsafeKey, ['reason' => 'digits', 'ability' => 'view', 'key' => '123'], 'the key of view, 123, is made of digits only, so it gets no row', 'pin a key with key: or keys: on the attribute, or under overrides in config/fin-protector.php'],
    'a key with a character no name can hold' => [FindingType::UnsafeKey, ['reason' => 'character', 'character' => '*', 'sources' => ['config', 'plugin:acme']], 'the key holds *, which a permission name cannot hold, so it gets no row (from config, plugin:acme)', 'pin another key with key: or keys: on the attribute or under overrides in config/fin-protector.php, or rename the custom key'],
    'a key that is too long' => [FindingType::UnsafeKey, ['reason' => 'length', 'limit' => 255, 'sources' => ['config']], 'the key is longer than 255 characters, so it gets no row (from config)', 'pin another key with key: or keys: on the attribute or under overrides in config/fin-protector.php, or rename the custom key'],
    'a resolver that fits no contract' => [FindingType::ResolverFailed, ['class' => 'App\\Keys', 'expected' => 'BuildsKeys', 'message' => 'does not fit.'], 'App\\Keys could not be used: does not fit (expected BuildsKeys)', 'correct the class under resolvers in config/fin-protector.php'],
    'a discovery that threw' => [FindingType::ResolverFailed, ['class' => 'App\\Discovery', 'message' => 'boom'], 'App\\Discovery could not be used: boom', 'correct the class under resolvers in config/fin-protector.php'],
    'a panel the discovery class made up' => [FindingType::ResolverFailed, ['message' => 'Panel [x] is not registered'], 'Panel [x] is not registered', 'correct the discovery class under resolvers in config/fin-protector.php'],
]);

it('says of a panel whose widgets could not be listed that the panel, not a class, is to be mended', function (): void {
    $words = (new FindingTexts)->ofFinding(new Finding(FindingType::ClassFailed, 'desk', ['method' => 'getWidgets', 'message' => 'boom'], 'desk'));

    expect($words)->toBe([
        'text' => 'getWidgets could not be asked, so not all its widgets were checked: boom',
        'wayOut' => 'mend the widget of the panel that fails',
    ]);
});

it('prints a detail that is no text, and throws nothing', function (): void {
    $texts = new FindingTexts;

    expect($texts->ofFinding(new Finding(FindingType::UnknownArgument, 'Subject', ['layer' => 'class', 'argument' => 0]))['text'])->toBe('the attribute has an argument the package does not know, 0')
        ->and($texts->ofFinding(new Finding(FindingType::PluginFailed, 'acme', ['reason' => 'entry is not key => fields', 'entry' => ['a', ['b', 3]]]))['text'])->toEndWith(' (a, b, 3)');

    // Whatever stands under whatever name, every type still gets its two sentences.
    $names = ['layer', 'argument', 'plugin', 'on', 'message', 'method', 'reason', 'field', 'expected', 'given', 'ability', 'resource', 'model', 'entry', 'key', 'character', 'limit', 'sources', 'class'];

    foreach ([null, 7, 1.5, true, '', [], [null], new stdClass, FindingType::UnsafeKey] as $odd) {
        foreach (FindingType::cases() as $type) {
            $words = $texts->ofFinding(new Finding($type, 'Subject', array_fill_keys($names, $odd)));

            expect($words['text'])->not->toBe('')
                ->and($words['wayOut'])->not->toBe('');
        }
    }
});

it('puts a message of several lines on one line, and takes its full stop off', function (): void {
    $words = (new FindingTexts)->ofFinding(new Finding(FindingType::MethodFailed, 'Subject', ['method' => 'getPermissionKey', 'message' => "the ledger\n   is closed."]));

    expect($words['text'])->toBe('getPermissionKey() threw: the ledger is closed');

    finProtectorExpectSentences($words);
});

it('words :dataset, two sources of one permission', function (CollisionType $type, array $keys, array $sources, array $models, string $text, string $wayOut): void {
    $words = (new FindingTexts)->ofCollision(new Collision($type, $keys, $sources, $models));

    expect($words)->toBe(['text' => $text, 'wayOut' => $wayOut])
        ->and($wayOut)->toContain('key:')->toContain('overrides');

    finProtectorExpectSentences($words);
})->with([
    'one key' => [CollisionType::SameKey, ['a.view'], ['App\\A', 'App\\B'], [], 'built by 2 sources: App\\A, App\\B', 'pin a key of its own on one of them, with key: or keys: on its attribute or under overrides in the config'],
    'one key, a custom one' => [CollisionType::SameKey, ['a.view'], ['App\\A', 'config'], [], 'built by 2 sources: App\\A, config', 'pin a key of its own on one of them, with key: or keys: on its attribute or under overrides in the config, or rename the custom key'],
    'two spellings' => [CollisionType::CaseOnly, ['a.view', 'A.View'], ['App\\A', 'App\\B'], [], 'a.view, A.View differ only in case (App\\A, App\\B)', 'pin one spelling on both, or another key on one of them, with key: or keys: on its attribute or under overrides in the config'],
    'two spellings, one of a plugin' => [CollisionType::CaseOnly, ['a.view', 'A.View'], ['App\\A', 'plugin:acme'], [], 'a.view, A.View differ only in case (App\\A, plugin:acme)', 'pin one spelling on both, or another key on one of them, with key: or keys: on its attribute or under overrides in the config, or rename the custom key'],
    'two spellings that hold a line end' => [CollisionType::CaseOnly, ["a\nview", "A\nView"], ['App\\A'], [], 'a view, A View differ only in case (App\\A)', 'pin one spelling on both, or another key on one of them, with key: or keys: on its attribute or under overrides in the config'],
    'an ability\'s name' => [CollisionType::AbilityName, ['publish'], ['App\\A'], ['App\\Models\\Post', 'App\\Models\\Page'], 'the key is the name of an ability of App\\Models\\Post, App\\Models\\Page, so holding it answers that policy check (App\\A)', 'pin a key that is no ability\'s name on its source, with key: or keys: on its attribute or under overrides in the config'],
    'an ability\'s name no resource offers' => [CollisionType::AbilityName, ['reorder'], ['config'], [], 'the key is the name of an ability, so holding it answers that policy check (config)', 'pin a key that is no ability\'s name on its source, with key: or keys: on its attribute or under overrides in the config, or rename the custom key'],
]);

it('takes a source whose class name begins like a custom permission\'s for a class', function (): void {
    $words = (new FindingTexts)->ofCollision(new Collision(CollisionType::SameKey, ['a.view'], ['configurator', 'pluginA'], []));

    expect($words['wayOut'])->not->toContain('rename');
});
