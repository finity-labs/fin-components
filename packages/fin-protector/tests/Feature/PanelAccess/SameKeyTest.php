<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use Illuminate\Support\Facades\Process;

/**
 * A panel pinned to a key that a class already has. Whoever holds that key
 * for the class gets into the panel, so the registry reports the key as one
 * key from two sources and the check prints an error.
 */
it('lets the holders of a class\'s key into a panel that is pinned to it, over a posted login and a page inside', function (): void {
    config()->set('fin-protector.panels', ['front' => ['access' => 'post.viewAny']]);

    expect($this->enter('/front', 'web', $this->member(['web' => ['post.viewAny']])))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['front-panel.access']])))->toBe([false, 302]);
});

it('reports that key as a collision of the class and the panel, and the check prints it as an error', function (): void {
    Process::fake();
    config()->set('fin-protector.panels', ['front' => ['access' => 'post.viewAny']]);
    FinProtector::forget();

    $collisions = array_values(array_filter(FinProtector::collisions(), static fn ($collision): bool => $collision->keys === ['post.viewAny']));

    [$exit, , $printed] = finProtectorCheck(['--json' => true]);
    $found = array_values(array_filter(json_decode($printed, true, flags: JSON_THROW_ON_ERROR)['findings'], static fn (array $finding): bool => $finding['subject'] === 'post.viewAny' && $finding['type'] === 'same-key'));

    expect($collisions)->toHaveCount(1)
        ->and([$collisions[0]->type, $collisions[0]->sources])->toBe([CollisionType::SameKey, [Post::class, 'panel:front']])
        ->and($exit)->toBe(1)
        ->and($found)->toHaveCount(1)
        ->and($found[0]['level'])->toBe('error')
        ->and($found[0]['text'])->toBe('built by 2 sources: '.Post::class.', panel:front');
});
