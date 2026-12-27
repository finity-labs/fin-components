<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Support\Text;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Stringable;

it('reduces what Filament hands back for a label to plain text', function (mixed $given, ?string $text): void {
    expect(Text::plain($given))->toBe($text);
})->with([
    'a string' => ['Posts', 'Posts'],
    'HTML' => [new HtmlString('<b>Things</b> &amp; more'), 'Things & more'],
    'a stringable' => [new Stringable('Sales Report'), 'Sales Report'],
    'an empty string' => ['', null],
    'null' => [null, null],
    'an array' => [['Posts'], null],
]);

it('turns a name into words in sentence case', function (string $name, string $words): void {
    expect(Text::headline($name))->toBe($words);
})->with([
    ['RevenueChart', 'Revenue chart'],
    ['markAsPaid', 'Mark as paid'],
    ['impersonate-users', 'Impersonate users'],
    ['acme.purge', 'Acme purge'],
    ['Reports:export-all.v2', 'Reports export all v2'],
    // Capitals in a row are split into letters, as Filament splits them in its own model labels.
    ['APIKeyWidget', 'A p i key widget'],
]);

it('translates a text, and keeps it as written when the translator does not hand back a string', function (): void {
    app('translator')->addLines(['permissions.blog' => 'Blog posts'], 'en');

    expect(Text::translate('permissions.blog'))->toBe('Blog posts')
        ->and(Text::translate('Blog'))->toBe('Blog')
        ->and(__('validation'))->toBeArray()
        ->and(Text::translate('validation'))->toBe('validation')
        ->and(Text::translate(''))->toBe('');
});

it('puts a text of someone else\'s on one line', function (string $given, string $line): void {
    expect(Text::oneLine($given))->toBe($line);
})->with([
    'line ends' => ["the ledger\nis\r\nclosed", 'the ledger is closed'],
    'tabs and runs of blanks' => ["the\t\tledger   is \t closed", 'the ledger is closed'],
    'blanks at both ends' => ["\n  the ledger is closed \t\n", 'the ledger is closed'],
    'one line already' => ['the ledger is closed.', 'the ledger is closed.'],
    'an empty string' => ['', ''],
    'nothing but blanks' => [" \n\t ", ''],
]);

it('tells a name made only of digits, or one PHP keeps as a number in an array, from any other', function (mixed $name, bool $isNumber): void {
    expect(Text::isNumber($name))->toBe($isNumber);
})->with([
    'digits' => ['2024', true],
    'digits with a leading zero' => ['007', true],
    'zero' => ['0', true],
    'a number' => [2024, true],
    'a negative number as text' => ['-5', true],
    'the smallest number as text' => [(string) PHP_INT_MIN, true],
    'more digits than a number holds' => ['99999999999999999999', true],
    'a negative one that PHP keeps as text' => ['-99999999999999999999', false],
    'minus zero' => ['-0', false],
    'a plus sign' => ['+5', false],
    'a leading space' => [' 5', false],
    'an exponent' => ['1e3', false],
    'digits and a dot' => ['2024.1', false],
    'digits and a letter' => ['v2', false],
    'a key' => ['order.view', false],
    'an empty string' => ['', false],
    'null' => [null, false],
]);
