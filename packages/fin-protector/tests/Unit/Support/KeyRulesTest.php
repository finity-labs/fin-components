<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Support\KeyRules;
use Illuminate\Database\Schema\Builder;

it('gives no reason for a key that can be a permission name', function (string $key): void {
    expect(KeyRules::refusal($key))->toBeNull()
        ->and(KeyRules::refusals($key))->toBe([]);
})->with([
    'a dotted key' => ['order.view'],
    'an ability and a model' => ['ViewAny:Role'],
    'digits and a letter' => ['v2'],
    'an exponent' => ['1e1'],
    'a blank inside' => ['mark as paid'],
    'a blank at the end' => ['order.view '],
    'an accent' => ['póst.view'],
]);

it('gives the reason a key cannot be one', function (string $key, ?string $reason): void {
    expect(KeyRules::refusal($key))->toBe($reason);
})->with([
    'an empty key' => ['', 'empty'],
    'digits' => ['123', 'digits'],
    'digits with a leading zero' => ['007', 'digits'],
    'a number PHP keeps as one in an array' => ['-5', 'digits'],
    'a star' => ['reports.*', 'character'],
    'a comma' => ['a,b', 'character'],
    'a bar' => ['a|b', 'character'],
    '256 characters' => [str_repeat('k', 256), 'length'],
    '255 characters' => [str_repeat('k', 255), null],
    // Characters are counted, not bytes: 255 of these are 510 bytes.
    '255 characters of two bytes each' => [str_repeat('é', 255), null],
    '256 characters of two bytes each' => [str_repeat('é', 256), 'length'],
    // The first reason, in the order empty, digits, character, length.
    'digits past the limit' => [str_repeat('7', 256), 'digits'],
    'a star past the limit' => [str_repeat('*', 256), 'character'],
]);

it('gives every reason with its detail, the character or the limit', function (): void {
    expect(KeyRules::refusals(''))->toBe([['empty', null]])
        ->and(KeyRules::refusals('123'))->toBe([['digits', null]])
        ->and(KeyRules::refusals('reports.*'))->toBe([['character', '*']])
        ->and(KeyRules::refusals('a,b'))->toBe([['character', ',']])
        ->and(KeyRules::refusals('a|b'))->toBe([['character', '|']])
        // One row per character found, in the rules' own order and not the key's.
        ->and(KeyRules::refusals('a|b,c*d'))->toBe([['character', '*'], ['character', ','], ['character', '|']])
        ->and(KeyRules::refusals('a**b'))->toBe([['character', '*']])
        ->and(KeyRules::refusals(str_repeat('k', 256)))->toBe([['length', 255]])
        ->and(KeyRules::refusals(str_repeat('|', 256)))->toBe([['character', '|'], ['length', 255]])
        ->and(KeyRules::refusals(str_repeat('7', 256)))->toBe([['digits', null], ['length', 255]]);
});

it('reads the limit from the schema builder\'s default string length', function (): void {
    $limit = Builder::$defaultStringLength;

    try {
        // What a host sets with Schema::defaultStringLength(191).
        Builder::$defaultStringLength = 191;

        expect(KeyRules::refusal(str_repeat('k', 191)))->toBeNull()
            ->and(KeyRules::refusal(str_repeat('k', 192)))->toBe('length')
            ->and(KeyRules::refusals(str_repeat('k', 192)))->toBe([['length', 191]]);
    } finally {
        Builder::$defaultStringLength = $limit;
    }

    expect($limit)->toBe(255)
        ->and(KeyRules::refusal(str_repeat('k', 192)))->toBeNull();
});
