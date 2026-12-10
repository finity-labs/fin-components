<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Registry\PolicyInspector;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use Illuminate\Support\Facades\Gate;

/**
 * The policy is written to a file by the test, so the formatter never sees
 * it and each way of writing a key stays as it is here.
 */
it('reads a key as named only when the method holds it as one whole string', function (): void {
    $class = 'WrittenPolicy'.bin2hex(random_bytes(4));
    $bare = tempnam(sys_get_temp_dir(), 'policy');
    $file = $bare.'.php';

    try {
        file_put_contents($file, <<<PHP
        <?php
        trait {$class}Shared { public function restore(\$user) { return \$user->can('thing.restore'); } }
        class {$class} {
            use {$class}Shared;
            public function viewAny(\$user) { return \$user->can("thing.viewAny"); }
            public function view(\$user) { return \$user->hasPermissionTo('thing.view', 'web'); }
            public function create(\$user) { /* 'thing.create' */ return true; }
            public function update(\$user) { return \$user->can('thing.' . 'update'); }
            public function delete(\$user) { return \$user->can('shop.thing.delete'); }
            public function deleteAny(\$user) { return \$user->can(self::KEY); }
            public function replicate(\$user) { return \$user->can("thing.{\$this->ability()}"); }
            public function reorder(\$user) { return \$user->can('Thing.Reorder'); }
            const KEY = 'thing.deleteAny';
            private function ability() { return 'replicate'; }
        }
        PHP);

        require $file;
        Gate::policy(Thing::class, $class);

        $keys = [];

        foreach (['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'restore', 'replicate', 'reorder', 'publish'] as $ability) {
            $keys[$ability] = 'thing.'.$ability;
        }

        $report = (new PolicyInspector)->inspect(Thing::class, $keys);
    } finally {
        foreach ([$file, $bare] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    expect($report->gaps)->toBe([
        'create' => PolicyGap::KeyNotNamed,
        'update' => PolicyGap::KeyNotNamed,
        'delete' => PolicyGap::KeyNotNamed,
        'deleteAny' => PolicyGap::KeyNotNamed,
        'replicate' => PolicyGap::KeyNotNamed,
        'reorder' => PolicyGap::KeyNotNamed,
        'publish' => PolicyGap::MissingMethod,
    ])->and($report->hasBefore)->toBeFalse();
});
