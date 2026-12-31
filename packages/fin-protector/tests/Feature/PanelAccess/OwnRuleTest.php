<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\ActiveMember;

/**
 * A user model that writes canAccessPanel() itself keeps its own conditions
 * and asks for the permission with the helper beside them.
 */
beforeEach(function (): void {
    $this->usesModel(ActiveMember::class);
});

it('keeps the app\'s own condition beside the permission, over a posted login and a page inside', function (string $name, array $held, array $answer): void {
    $user = $this->member($held, $name);

    expect($this->enter('/front', 'web', $user))->toBe($answer);
})->with([
    'the permission and the condition' => ['Member', ['web' => ['front-panel.access']], [true, 200]],
    'the permission without the condition' => ['Blocked', ['web' => ['front-panel.access']], [false, 302]],
    'the condition without the permission' => ['Member', ['web' => ['something.else']], [false, 302]],
    'neither' => ['Blocked', [], [false, 302]],
]);

it('answers the permission alone from the helper, whatever the model\'s own method says', function (): void {
    $blocked = $this->member(['web' => ['front-panel.access']], 'Blocked');
    $front = Filament::getPanel('front');
    $back = Filament::getPanel('back-desk');

    expect($blocked->hasPanelPermission($front))->toBeTrue()
        ->and($blocked->canAccessPanel($front))->toBeFalse()
        ->and($blocked->hasPanelPermission($back))->toBeFalse()
        ->and($blocked->panelPermissionKey($back))->toBe('back-desk-panel.access');
});

it('turns the user away on the next page inside once the app\'s own condition fails', function (): void {
    $user = $this->member(['web' => ['front-panel.access']]);

    expect($this->enter('/front', 'web', $user))->toBe([true, 200]);

    $user->forceFill(['name' => 'Blocked'])->save();

    $this->nextRequest()->get('/front')->assertForbidden();
});
