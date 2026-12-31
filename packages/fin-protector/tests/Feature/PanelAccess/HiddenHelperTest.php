<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\PanelReading;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsOwnHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildAddsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperForOnePanel;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\PermissionRegistrar;

/**
 * A user model with the trait whose canAccessPanel() calls a
 * hasPanelPermission() that is not the trait's own: whom the check counts
 * for it, and what a run of the command prints. Four panels: admin, staff
 * and front on web, back-desk on backoffice. The model's own helper lets in
 * a user named "Trusted" and nobody else.
 */
const FIN_PROTECTOR_HELPER_PANEL_KEYS = [
    'web' => ['admin-panel.access', 'staff-panel.access', 'front-panel.access'],
    'backoffice' => ['back-desk-panel.access'],
];

/**
 * What people() says, as type, panel, text and count, with the row of every
 * key the editor offers in place.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: int|null}>
 */
function finProtectorPeopleOfOwnHelper(): array
{
    finProtectorRowsInPlace();
    test()->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return array_map(
        static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject, $finding->text, $finding->count],
        app(PanelReading::class)->people(app(RowPlanner::class)->plan(null)),
    );
}

it('counts who gets in today by the model\'s own helper and would be refused once the key is asked for', function (string $model): void {
    $this->usesModel($model);

    // The helper lets these two in today. One holds the key of one panel, the other holds nothing.
    $this->member(['web' => ['admin-panel.access']], 'Trusted');
    $without = $this->member([], 'Trusted');
    // This one holds every panel's key and is turned away today, so the permission takes nothing from them.
    $refusedToday = $this->member(FIN_PROTECTOR_HELPER_PANEL_KEYS);

    expect(finProtectorPeopleOfOwnHelper())->toBe([
        ['users-refused', 'admin', '1 of the 2 users who get in today would be refused once admin-panel.access is asked for', 1],
        ['users-refused', 'staff', '2 of the 2 users who get in today would be refused once staff-panel.access is asked for', 2],
        ['users-refused', 'front', '2 of the 2 users who get in today would be refused once front-panel.access is asked for', 2],
        ['users-refused', 'back-desk', '2 of the 2 users who get in today would be refused once back-desk-panel.access is asked for', 2],
    ])
        // The count is of today's answers: over a posted login the user without a key gets in, and the holder of every key does not.
        ->and($this->enter('/front', 'web', $without))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $refusedToday))->toBe([false, 302]);
})->with([
    'a helper of its own beside a method of its own' => [CallsOwnHelper::class],
    'a child that only adds a helper of its own beside its parent\'s method' => [ChildAddsHelper::class],
]);

it('counts for a model whose method asks its own helper for one panel and hands the others on to the trait\'s method whom that helper lets in, and nobody for the panels the trait answers', function (): void {
    $this->usesModel(HelperForOnePanel::class);

    // The helper lets these two into front today. One holds its key, the other holds nothing.
    $this->member(['web' => ['front-panel.access']], 'Trusted');
    $without = $this->member([], 'Trusted');
    // This one holds every panel's key: the trait's method lets them into the three other panels, and the helper turns them away from front.
    $holder = $this->member(FIN_PROTECTOR_HELPER_PANEL_KEYS);

    expect(finProtectorPeopleOfOwnHelper())->toBe([
        ['users-refused', 'front', '1 of the 2 users who get in today would be refused once front-panel.access is asked for', 1],
    ])
        ->and($this->enter('/front', 'web', $without))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $holder))->toBe([false, 302])
        ->and($this->enter('/back', 'backoffice', $holder))->toBe([true, 200])
        ->and($this->enter('/back', 'backoffice', $without))->toBe([false, 302]);
});

it('says of a row no role holds how many the model\'s own helper lets in today, in the same finding', function (): void {
    $this->usesModel(CallsOwnHelper::class);
    $this->member(['web' => ['admin-panel.access', 'staff-panel.access'], 'backoffice' => ['back-desk-panel.access']], 'Trusted');

    expect(finProtectorPeopleOfOwnHelper())->toBe([
        ['panel-unheld', 'front', 'no role holds front-panel.access: once it is asked for, only a super admin, or a user who was given it directly, can open the panel; 1 of the 1 user who gets in today would be refused', 1],
    ]);
});

it('prints the warning with its way out for every panel of such a model, under the type not-enforced, and the count beside it', function (): void {
    Process::fake();
    $this->usesModel(CallsOwnHelper::class);
    // One user the helper lets in today, who holds no key, and one it turns away, who holds them all.
    $this->member([], 'Trusted');
    $this->member(FIN_PROTECTOR_HELPER_PANEL_KEYS);
    finProtectorRowsInPlace();
    $this->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $model = CallsOwnHelper::class;
    $line = static fn (string $panel): string => "Warning {$panel} canAccessPanel() of {$model} calls a hasPanelPermission() that is not the trait's own, so nothing asks for {$panel}-panel.access and its box decides nothing yet: rename or remove the hasPanelPermission() that hides the trait's on {$model}, so that the call reaches the trait";

    [, $lines] = finProtectorCheck();
    $findings = json_decode(finProtectorCheck(['--json' => true])[2], true, flags: JSON_THROW_ON_ERROR)['findings'];
    $ofPanels = array_values(array_filter($findings, static fn (array $finding): bool => $finding['type'] === 'not-enforced' && in_array($finding['subject'], ['admin', 'staff', 'front', 'back-desk'], true)));

    expect(array_values(array_filter($lines, static fn (string $printed): bool => str_contains($printed, 'hasPanelPermission()'))))->toBe([
        $line('admin'),
        $line('back-desk'),
        $line('front'),
        $line('staff'),
    ])
        ->and(array_map(static fn (array $finding): array => [$finding['level'], $finding['subject'], $finding['guard'], $finding['way_out']], $ofPanels))->toBe([
            ['warning', 'admin', 'web', "rename or remove the hasPanelPermission() that hides the trait's on {$model}, so that the call reaches the trait"],
            ['warning', 'back-desk', 'backoffice', "rename or remove the hasPanelPermission() that hides the trait's on {$model}, so that the call reaches the trait"],
            ['warning', 'front', 'web', "rename or remove the hasPanelPermission() that hides the trait's on {$model}, so that the call reaches the trait"],
            ['warning', 'staff', 'web', "rename or remove the hasPanelPermission() that hides the trait's on {$model}, so that the call reaches the trait"],
        ])
        ->and($lines)->toContain('Warning front 1 of the 1 user who gets in today would be refused once front-panel.access is asked for: tick its box on their roles, on the Roles screen, before the user model asks for it')
        ->and(array_values(array_filter($lines, static fn (string $printed): bool => str_contains($printed, 'would be refused'))))->toHaveCount(4);
});
