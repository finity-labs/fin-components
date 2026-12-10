<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\ListPosts;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use Symfony\Component\Process\Process;

/**
 * Starts the standalone script in a PHP process of its own and waits for it.
 */
function finProtectorStandaloneRun(string ...$arguments): Process
{
    $root = dirname(__DIR__, 2);

    $process = new Process([PHP_BINARY, $root.'/tests/Fixtures/standalone/without-package.php', $root.'/vendor/autoload.php', ...$arguments]);
    $process->run();

    return $process;
}

it('loads and runs a declaring class where the package cannot be loaded', function (): void {
    $process = finProtectorStandaloneRun();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput());

    $seen = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

    expect($seen['model'])->toBe(Post::class)
        ->and($seen['pages'])->toBe(['index' => ListPosts::class, 'analytics' => PostAnalytics::class])
        ->and($seen['methods'])->toBe(['approve' => 'Approve post'])
        ->and($seen['loaded'])->toBe([true, true, true])
        ->and($seen['plugin'])->toBe(['acme.purge', 'acme.export'])
        ->and($seen['attribute'])->toBe(Permissions::class)
        ->and($seen['arguments'])->toBe(['add' => ['publish' => 'Publish post'], 'except' => ['deleteAny'], 'group' => 'Blog'])
        ->and($seen['packageClassesLoaded'])->toBe([]);
});

it('fails that process when something does ask for a package class', function (): void {
    $process = finProtectorStandaloneRun('--instantiate');

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('The package class ['.Permissions::class.'] was asked for.');
});
