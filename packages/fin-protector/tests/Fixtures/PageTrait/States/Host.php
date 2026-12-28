<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States;

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\ClosedProfile;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ThingsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitPageResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;

/**
 * A host whose two panels carry the classes a test names: desk on the guard
 * web and counter on the guard counter. Where a resource is among them, its
 * model has a policy that is whole, so a check of the host finds nothing but
 * what it finds of the pages and the widgets.
 */
final class Host
{
    /**
     * @param  list<class-string>  $desk  pages, widgets and resources
     * @param  list<class-string>  $counter
     * @param  array<string, mixed>  $config  below fin-protector
     */
    public static function make(array $desk = [], array $counter = [], array $config = []): HostTree
    {
        $tree = HostTree::make();
        $resources = [];

        foreach (['desk' => $desk, 'counter' => $counter] as $id => $classes) {
            $panel = Filament::getPanel($id);

            foreach ($classes as $class) {
                match (true) {
                    is_subclass_of($class, Resource::class) => $panel->resources([$resources[] = $class]),
                    is_subclass_of($class, Widget::class) => $panel->widgets([$class]),
                    default => $panel->pages([$class]),
                };
            }
        }

        if ($resources !== []) {
            $config['overrides'] = [...array_fill_keys($resources, ['only' => ['viewAny']]), ...$config['overrides'] ?? []];
            $tree->policy('Policies\\ThingPolicy', finProtectorPolicyCode($tree->root.'Policies\\ThingPolicy', finProtectorMethods(['viewAny' => 'thing.viewAny', 'view' => 'thing.view']), [User::class]));
            Gate::policy(Thing::class, $tree->root.'Policies\\ThingPolicy');
        }

        foreach ($config as $setting => $value) {
            config()->set('fin-protector.'.$setting, $value);
        }

        app(PermissionRegistry::class)->forget();

        return $tree;
    }

    /**
     * Every state a page or a widget can be in, but for those another
     * setting of the whole app makes: a panel that is left out, a resolver
     * of the app's own.
     */
    public static function every(): HostTree
    {
        Filament::getPanel('desk')->profile(ClosedProfile::class);

        return self::make(
            desk: [
                Pages\ListedOpen::class,
                Pages\ListedYes::class,
                Pages\InheritsYes::class,
                Pages\ListedByKey::class,
                Pages\ListedRule::class,
                Pages\NotListed::class,
                Pages\Closed::class,
                Pages\AsksIt::class,
                Pages\Forgot::class,
                Pages\DigitKey::class,
                Pages\LeftOut::class,
                Pages\LeftOutForgot::class,
                Pages\LeftOutOpen::class,
                Pages\Hub::class,
                Pages\OpenHub::class,
                Pages\InHub::class,
                Pages\InHubListed::class,
                Pages\InHubClosed::class,
                Pages\InHubRule::class,
                Pages\InOpenHub::class,
                Timeline::class,
                Widgets\ListedStats::class,
                Widgets\YesStats::class,
                Widgets\RuleStats::class,
                Widgets\StatsWithAccess::class,
                Widgets\ClosedStats::class,
                EntryCount::class,
                ThingsResource::class,
                TraitResource::class,
                TraitPageResource::class,
            ],
            counter: [
                Pages\ListedOpen::class,
                Pages\ListedRule::class,
                Pages\Closed::class,
                Pages\Forgot::class,
                Pages\LeftOut::class,
                Pages\InHub::class,
                Widgets\ListedStats::class,
            ],
            config: [
                'exclude' => [Pages\LeftOut::class, Pages\LeftOutForgot::class, Pages\LeftOutOpen::class],
                'overrides' => [Timeline::class => [], EntryCount::class => []],
            ],
        );
    }
}
