<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Editor\CollisionLines;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports as ReportsPage;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\Reports as ReportsWidget;

/**
 * The boxes of a tree that carry one offered key, as "section / row" names.
 *
 * @param  array<string, mixed>  $tree
 *
 * @return list<string>
 */
function finProtectorBoxesOf(array $tree, string $key): array
{
    $place = array_search($key, $tree['keys'], true);
    $boxes = [];

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                foreach ($row['boxes'] as $cell) {
                    if (! isset($cell[2]) && $cell[0] === $place) {
                        $boxes[] = $section['label'].' / '.$row['label'];
                    }
                }
            }
        }
    }

    return $boxes;
}

it('flags two classes with one short name as one permission when the template leaves the folders out, and draws a box for each', function (): void {
    Filament::getPanel('admin')->widgets([ReportsWidget::class]);
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);

    $tree = app(PermissionTree::class)->for('web');
    $lines = app(CollisionLines::class)->all();

    expect(FinProtector::collisions())->toEqual([new Collision(CollisionType::SameKey, ['View:Reports'], [ReportsPage::class, ReportsWidget::class])])
        ->and(array_count_values($tree['keys'])['View:Reports'])->toBe(1)
        ->and(finProtectorBoxesOf($tree, 'View:Reports'))->toBe(['Admin panel / Reports', 'Admin panel / Reports'])
        ->and(trans_choice($lines[0]['line'], $lines[0]['count'], $lines[0]['parameters']))->toBe('Reports (page) and Reports (widget) are one permission, View:Reports. Ticking one ticks the other.');
});

it('gives two resources on one model one key and a row of boxes each under that template, and calls it no collision', function (): void {
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);

    $tree = app(PermissionTree::class)->for('web');

    expect(finProtectorEntry(PostResource::class, 'admin')->keys['viewAny'])->toBe('ViewAny:Post')
        ->and(finProtectorEntry(PostReviewResource::class, 'staff')->keys['viewAny'])->toBe('ViewAny:Post')
        ->and(FinProtector::collisions())->toBe([])
        ->and(array_count_values($tree['keys'])['ViewAny:Post'])->toBe(1)
        ->and(finProtectorBoxesOf($tree, 'ViewAny:Post'))->toBe(['Admin panel / Posts', 'Staff panel / Posts', 'Staff panel / Posts']);
});
