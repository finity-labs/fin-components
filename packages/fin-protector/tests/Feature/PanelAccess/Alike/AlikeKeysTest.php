<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\PanelAccess;
use Illuminate\Support\Facades\Process;

/**
 * Two panels, MyPanel and my_panel, whose ids build one access key. Nobody
 * chose that, and the box of one opens the other: the registry reports it
 * as one key from two sources, which the check prints as an error.
 */
it('builds one key for the two panels, so a holder of it gets into both over a posted login and a page inside', function (): void {
    $access = app(PanelAccess::class);
    $holder = $this->member(['web' => ['my-panel-panel.access']]);

    expect($access->key(Filament::getPanel('MyPanel')))->toBe('my-panel-panel.access')
        ->and($access->key(Filament::getPanel('my_panel')))->toBe('my-panel-panel.access')
        ->and($this->enter('/my-upper', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/my-lower', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/my-lower', 'web', $this->member(['web' => ['front-panel.access']])))->toBe([false, 302]);
});

it('reports the key as a collision of the two panels, and the check prints it as an error', function (): void {
    Process::fake();

    $collisions = array_values(array_filter(FinProtector::collisions(), static fn ($collision): bool => $collision->keys === ['my-panel-panel.access']));

    [$exit, , $printed] = finProtectorCheck(['--json' => true]);
    $found = array_values(array_filter(json_decode($printed, true, flags: JSON_THROW_ON_ERROR)['findings'], static fn (array $finding): bool => $finding['subject'] === 'my-panel-panel.access' && $finding['type'] === 'same-key'));

    expect($collisions)->toHaveCount(1)
        ->and([$collisions[0]->type, $collisions[0]->sources])->toBe([CollisionType::SameKey, ['panel:MyPanel', 'panel:my_panel']])
        ->and($exit)->toBe(1)
        ->and($found)->toHaveCount(1)
        ->and($found[0]['level'])->toBe('error')
        ->and($found[0]['text'])->toBe('built by 2 sources: panel:MyPanel, panel:my_panel');
});

it('reports the key also where one of the two is under exclude_panels: the other\'s box still opens it', function (): void {
    Process::fake();
    config()->set('fin-protector.exclude_panels', ['MyPanel']);
    FinProtector::forget();

    $holder = $this->member(['web' => ['my-panel-panel.access']]);
    $collisions = array_values(array_filter(FinProtector::collisions(), static fn ($collision): bool => $collision->keys === ['my-panel-panel.access']));

    [$exit, , $printed] = finProtectorCheck(['--json' => true]);
    $found = array_values(array_filter(json_decode($printed, true, flags: JSON_THROW_ON_ERROR)['findings'], static fn (array $finding): bool => $finding['subject'] === 'my-panel-panel.access' && $finding['type'] === 'same-key'));

    // The panel that is left out has no box, and the box of the other one opens it over a posted login.
    expect($this->enter('/my-upper', 'web', $holder))->toBe([true, 200])
        ->and($collisions)->toHaveCount(1)
        ->and([$collisions[0]->type, $collisions[0]->sources])->toBe([CollisionType::SameKey, ['panel:MyPanel', 'panel:my_panel']])
        ->and($exit)->toBe(1)
        ->and($found)->toHaveCount(1)
        ->and($found[0]['level'])->toBe('error');
});

it('reports nothing once one of the two is pinned to a key of its own, and each box then opens its panel alone', function (): void {
    config()->set('fin-protector.panels', ['my_panel' => ['access' => 'open-my-second-panel']]);
    FinProtector::forget();

    $first = $this->member(['web' => ['my-panel-panel.access']]);
    $second = $this->member(['web' => ['open-my-second-panel']]);

    expect(array_filter(FinProtector::collisions(), static fn ($collision): bool => in_array('my-panel-panel.access', $collision->keys, true)))->toBe([])
        ->and($this->enter('/my-upper', 'web', $first))->toBe([true, 200])
        ->and($this->enter('/my-lower', 'web', $first))->toBe([false, 302])
        ->and($this->enter('/my-lower', 'web', $second))->toBe([true, 200])
        ->and($this->enter('/my-upper', 'web', $second))->toBe([false, 302]);
});
