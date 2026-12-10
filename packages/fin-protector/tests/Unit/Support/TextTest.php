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

it('turns a name into words', function (string $name, string $words): void {
    expect(Text::headline($name))->toBe($words);
})->with([
    ['RevenueChart', 'Revenue Chart'],
    ['markAsPaid', 'Mark As Paid'],
    ['impersonate-users', 'Impersonate Users'],
    ['acme.purge', 'Acme Purge'],
    ['Reports:export-all.v2', 'Reports Export All V2'],
]);

it('translates a text, and keeps it as written when the translator does not hand back a string', function (): void {
    app('translator')->addLines(['permissions.blog' => 'Blog posts'], 'en');

    expect(Text::translate('permissions.blog'))->toBe('Blog posts')
        ->and(Text::translate('Blog'))->toBe('Blog')
        ->and(__('validation'))->toBeArray()
        ->and(Text::translate('validation'))->toBe('validation')
        ->and(Text::translate(''))->toBe('');
});
