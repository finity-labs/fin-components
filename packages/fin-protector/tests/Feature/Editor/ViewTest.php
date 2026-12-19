<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentAsset;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $this->role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->role->givePermissionTo(Permission::findOrCreate('thing.view', 'web'), Permission::findOrCreate('legacy.export', 'web'));
});

/**
 * The tree's wire:key in a page.
 */
function finProtectorTreeKey(string $html): string
{
    preg_match('/<div[^>]*data-fin-protector-tree[^>]*>/s', $html, $tag);
    preg_match('/wire:key="([^"]+)"/', $tag[0] ?? '', $key);

    return $key[1] ?? '';
}

it('registers its script as a Filament asset and loads it from there', function (): void {
    $src = FilamentAsset::getAlpineComponentSrc('permissions-field', 'finity-labs/fin-protector');

    expect($src)->toContain('/js/finity-labs/fin-protector/components/permissions-field.js');

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSeeHtml('x-load-src="'.e($src).'"');
});

it('holds no data in the script file: no key, no label, no description, no class name, no line under a row and no text the view hands it', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    config()->set('fin-protector.custom', ['media.purge' => ['label' => 'Purge the media library', 'description' => 'Deletes every file']]);
    FinProtector::forget();

    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');
    // A comment can use any word.
    $code = (string) preg_replace('/^\s*\/\/.*$/m', '', $script);
    $tree = app(PermissionTree::class)->for('web', withDetail: true);
    $kinds = ['key' => $tree['keys'], 'label' => $tree['labels'], 'detail' => array_merge(...$tree['details'])];

    foreach ($tree['sections'] as $section) {
        $kinds['heading'][] = $section['label'];

        foreach ($section['groups'] as $group) {
            $kinds['heading'][] = $group['label'];

            foreach ($group['rows'] as $row) {
                $kinds['label'][] = $row['label'];
                $kinds['description'][] = $row['description'] ?? null;
                $kinds['class'][] = $row['class'] ?? null;
                $kinds['shared'] = [...($kinds['shared'] ?? []), ...($row['shared'] ?? [])];
            }
        }
    }

    // What the view hands the script as text: every line of the package's own file, and Filament's lines the view prints.
    $kinds['line'] = [
        ...Arr::flatten((array) __('fin-protector::editor')),
        __('filament-forms::components.checkbox_list.actions.select_all.label'),
        __('filament-forms::components.checkbox_list.actions.deselect_all.label'),
        __('filament-forms::components.select.no_search_results_message'),
        __('filament-tables::table.fields.search.label'),
        __('filament-tables::table.fields.search.placeholder'),
    ];

    // A line with no word in it, like the comma a list is joined with, is no text to look for.
    $kinds = array_map(fn (array $texts): array => array_values(array_unique(array_filter($texts, fn (mixed $text): bool => is_string($text) && preg_match('/\pL{2}/u', $text) === 1))), $kinds);

    // Each kind is there to be looked for: a list that came back empty would hold nothing.
    expect(array_map(count(...), $kinds))->each->toBeGreaterThan(0)
        ->and(array_keys($kinds))->toEqualCanonicalizing(['key', 'label', 'detail', 'heading', 'description', 'class', 'shared', 'line'])
        ->and(count($kinds['key']))->toBeGreaterThan(20)
        ->and(count($kinds['line']))->toBeGreaterThan(40);

    foreach ($kinds as $kind => $texts) {
        foreach ($texts as $text) {
            // As it is, and as a script has to write a text that holds a backslash, which a class name does.
            foreach (array_unique([$text, addcslashes($text, '\\')]) as $written) {
                // One short word may be a word of code. It is refused between any of the three quotes a script can write a text in. Anything longer is refused wherever it stands.
                if (str_contains($text, ' ') || strlen($text) > 12) {
                    expect(str_contains($code, $written))->toBeFalse($kind.': '.$text);

                    continue;
                }

                foreach (["'", '"', '`'] as $quote) {
                    expect(str_contains($code, $quote.$written.$quote))->toBeFalse($kind.': '.$text);
                }
            }
        }
    }
});

it('names no class in the script file: every class name is in the view, where the host\'s theme finds it', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/permissions-field.js');
    // A comment can use any word.
    $code = (string) preg_replace('/^\s*\/\/.*$/m', '', $script);

    preg_match_all('/class="([^"]*)"/', $view, $attributes);

    // Every word of a class attribute that is shaped like a class name, the one a binding writes between quotes among them.
    $classes = array_values(array_unique(array_filter(
        array_map(fn (string $word): string => trim($word, "'"), preg_split('/\s+/', implode(' ', $attributes[1]), -1, PREG_SPLIT_NO_EMPTY) ?: []),
        fn (string $word): bool => preg_match('/^-?[a-z][a-z0-9:\/\[\]_.-]*$/', $word) === 1,
    )));

    expect(count($classes))->toBeGreaterThan(30)
        ->and($classes)->toContain('grid', 'text-sm', '-rotate-90', 'fin-protector-permissions');

    foreach ($classes as $class) {
        expect(preg_match('/(?<![\w-])'.preg_quote($class, '/').'(?![\w-])/', $code))->toBe(0, $class);
    }

    // None of Filament's own either, and nothing that sets a class from the script.
    expect($code)->not->toMatch('/\bfi-[a-z]/')
        ->and($code)->not->toMatch('/classList|className|[\'"`]class[\'"`]/');
});

it('sends the registry once with the page: a key is in the page once, and no row is drawn on the server', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    // post.publish is offered and not held, so nothing but the tree names it.
    expect(substr_count($html, 'post.publish'))->toBe(1)
        // The one row in the page is the template the script clones.
        ->and(substr_count($html, 'data-fin-protector-row'))->toBe(2)
        ->and(substr_count($html, 'data-fin-protector-tree'))->toBe(1);
});

it('carries a sentence for each reason a box can be disabled for, as a template the script reads', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    foreach (['character', 'length', 'empty', 'digits', 'case'] as $reason) {
        // A line missing from the language file comes back as its own name, on both sides of the first check.
        expect(__('fin-protector::editor.disabled.'.$reason))->toStartWith('Not selectable: ')
            ->and($html)->toContain('data-reason="'.$reason.'">'.e(__('fin-protector::editor.disabled.'.$reason)).'<');
    }
});

it('carries a template for a page row and one for a widget row, each with the package\'s own word for it', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    foreach (['page', 'widget'] as $type) {
        // Whatever Filament draws a badge with, the text inside the package's own marker is the package's line.
        preg_match('/<template x-ref="'.$type.'">\s*<span data-fin-protector-type="'.$type.'">(.*?)<\/span>\s*<\/template>/s', $html, $template);

        expect(trim(strip_tags($template[1] ?? '')))->toBe(__('fin-protector::editor.types.'.$type));
    }
});

it('hands the script the number of boxes up to which every group starts open: 500, or what the form sets', function (): void {
    expect(PermissionsField::OPEN_GROUPS_UP_TO)->toBe(500);

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSeeHtml('openUpTo: 500,');

    RoleFormResource::$configureField = fn (PermissionsField $field): PermissionsField => $field->openGroupsUpTo(fn (): int => 10);

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSeeHtml('openUpTo: 10,');
});

it('binds its state without the live modifier, so ticking sends nothing', function (): void {
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSeeHtml('$wire.$entangle(\'data.permissions\', false)');
});

it('keeps Livewire out of the tree, which the script alone draws', function (): void {
    preg_match('/<div[^>]*data-fin-protector-tree[^>]*>/s', Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html(), $tag);

    expect($tag[0] ?? '')->toContain('wire:ignore');
});

it('keeps the tree\'s element across a save that changed nothing in the registry', function (): void {
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $before = finProtectorTreeKey($page->html());

    $page->set('data.permissions', ['post.publish', 'thing.view'])->call('save')->assertHasNoErrors();

    expect($before)->not->toBe('')
        ->and(finProtectorTreeKey($page->html()))->toBe($before);
});

it('gives the tree\'s element another key once the registry changed, so the browser draws the boxes again', function (): void {
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $before = finProtectorTreeKey($page->html());

    // What the next request of an open page finds after a deploy: one more key.
    config()->set('fin-protector.custom', ['brand.new' => ['label' => 'Brand new']]);
    FinProtector::forget();

    $after = finProtectorTreeKey($page->set('data.name', 'renamed')->html());

    expect($before)->not->toBe('')
        ->and($after)->not->toBe('')
        ->and($after)->not->toBe($before);
});

it('gives the tree\'s element another key once the field became disabled, since the script is told so only when it starts', function (): void {
    $isDisabled = false;

    RoleFormResource::$configureField = function (PermissionsField $field) use (&$isDisabled): PermissionsField {
        return $field->disabled(function () use (&$isDisabled): bool {
            return $isDisabled;
        });
    };

    // One page, so the part of the key that names the component stays as it is.
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $enabled = finProtectorTreeKey($page->html());

    $isDisabled = true;
    $disabled = finProtectorTreeKey($page->set('data.name', 'renamed')->html());

    expect($enabled)->not->toBe('')
        ->and($disabled)->not->toBe('')
        ->and($disabled)->not->toBe($enabled);
});

it('gives the tree\'s element another key once the number of boxes up to which groups start open changed, since the script is told so only when it starts', function (): void {
    $upTo = 500;

    RoleFormResource::$configureField = function (PermissionsField $field) use (&$upTo): PermissionsField {
        return $field->openGroupsUpTo(function () use (&$upTo): int {
            return $upTo;
        });
    };

    // One page, so the part of the key that names the component stays as it is.
    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);
    $open = finProtectorTreeKey($page->html());

    $unchanged = finProtectorTreeKey($page->set('data.name', 'renamed')->html());

    $upTo = 5;
    $closed = finProtectorTreeKey($page->set('data.name', 'renamed again')->assertSeeHtml('openUpTo: 5,')->html());

    expect($open)->not->toBe('')
        ->and($unchanged)->toBe($open)
        ->and($closed)->not->toBe('')
        ->and($closed)->not->toBe($open);
});

it('keeps the tree\'s key when the field is drawn on another panel\'s tab, since the open tab is the browser\'s', function (): void {
    $field = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->instance()->form->getFlatFields()['permissions'];
    // The field drawn by itself, as the page draws it: the page around it would link to the panel it is drawn on.
    view()->share('errors', new ViewErrorBag);
    $roles = $field->toHtml();

    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $staff = $field->toHtml();

    expect($roles)->toContain('openTab: 2,')
        ->and($staff)->toContain('openTab: 1,')
        ->and(finProtectorTreeKey($roles))->not->toBe('')
        ->and(finProtectorTreeKey($staff))->toBe(finProtectorTreeKey($roles));
});

it('shows the line about unlisted permissions with their names, and only when there are some', function (): void {
    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSeeHtml('data-fin-protector-notice="unlisted"')
        ->assertSee('legacy.export');

    $this->role->revokePermissionTo('legacy.export');

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertDontSeeHtml('data-fin-protector-notice="unlisted"');
});

it('lists the unlisted permissions by name, whatever order the role was given them in', function (): void {
    // legacy.export came first, in the setup above.
    $this->role->givePermissionTo(Permission::create(['name' => 'legacy.purge', 'guard_name' => 'web']), Permission::create(['name' => 'legacy.archive', 'guard_name' => 'web']));

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSee('This role also holds 3 permissions that aren\'t listed here')
        ->assertSeeInOrder(['legacy.archive', 'legacy.export', 'legacy.purge']);
});

it('prints the name of an unlisted permission as text, whatever it holds', function (): void {
    $this->role->givePermissionTo(Permission::create(['name' => '<mark>legacy</mark> & "co"', 'guard_name' => 'web']));

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSeeHtml('data-fin-protector-notice="unlisted"')
        ->assertSee('<mark>legacy</mark> & "co"')
        ->assertDontSeeHtml('<mark>');
});

it('keeps a held key that is drawn as a disabled box out of the line about unlisted permissions', function (): void {
    config()->set('fin-protector.custom', ['bad|key' => ['label' => 'A key with a pipe']]);
    $this->role->revokePermissionTo('legacy.export');
    $this->role->givePermissionTo(Permission::findOrCreate('bad|key', 'web'));

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertDontSeeHtml('data-fin-protector-notice="unlisted"');
});

it('keeps a held name made only of digits, which is drawn as a disabled box too, out of that line', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['create' => '123']]]);
    $this->role->revokePermissionTo('legacy.export');
    $this->role->givePermissionTo(Permission::create(['name' => '123', 'guard_name' => 'web']));

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertDontSeeHtml('data-fin-protector-notice="unlisted"');
});

it('reads stored rows by exact name with spatie\'s wildcards on: a wildcard row is in that line, and a save leaves it with the role', function (): void {
    config()->set('permission.enable_wildcard_permission', true);
    $this->role->revokePermissionTo('legacy.export');
    $this->role->givePermissionTo(Permission::create(['name' => 'thing.*', 'guard_name' => 'web']));

    $reader = User::create(['name' => 'Reader', 'email' => 'reader@example.com']);
    $reader->assignRole($this->role);

    // The wildcard is live: it passes an ability the role holds no row for.
    expect($reader->hasPermissionTo('thing.update'))->toBeTrue();

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        // Not expanded into the boxes it would pass: only the row the role holds by that name is ticked.
        ->assertSet('data.permissions', ['thing.view'])
        ->assertSeeHtml('data-fin-protector-notice="unlisted"')
        ->assertSee('thing.*')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->role->permissions()->pluck('name')->sort()->values()->all())->toBe(['thing.*', 'thing.view']);
});

it('prints what the two notices say as text, whatever a key holds', function (): void {
    config()->set('app.debug', true);
    config()->set('fin-protector.custom', [
        // Two keys that differ only by case: a sentence about them in one notice and the line about their fix in the other.
        '<mark>Export</mark>' => [],
        '<mark>export</mark>' => [],
        // A key spatie cannot use: a declaration mistake, listed by its key.
        '<mark>bad</mark>|key' => [],
    ]);

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->assertSee('<mark>Export</mark> and <mark>export</mark> differ only in upper and lower case.')
        ->assertSee('<mark>Export</mark> and <mark>export</mark>: pin one spelling on both, or another key on one of them.')
        ->assertSee('<mark>bad</mark>|key')
        ->assertDontSeeHtml('<mark>');
});

it('shows declaration mistakes only with debug on', function (bool $debug): void {
    config()->set('app.debug', $debug);
    config()->set('fin-protector.custom', ['bad|key' => ['label' => 'A key with a pipe']]);

    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);

    $debug
        ? $page->assertSeeHtml('data-fin-protector-notice="findings"')
        : $page->assertDontSeeHtml('data-fin-protector-notice="findings"');
})->with([true, false]);

it('saves inside the page\'s own transaction when the panel turns them on, and the new permission applies at once', function (): void {
    Filament::getPanel('roles')->databaseTransactions();

    $user = User::create(['name' => 'Editor', 'email' => 'editor@example.com']);
    $user->assignRole($this->role);

    expect($user->can('post.publish'))->toBeFalse();

    Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])
        ->set('data.permissions', ['post.publish', 'thing.view'])
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->findOrFail($user->getKey())->can('post.publish'))->toBeTrue();
});

it('draws its search box with Filament\'s own word for it and binds it to the script alone: it filters on input, stops Enter and sends nothing', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    // What the package hands Filament's input, read where it is written: how Filament prints it is Filament's.
    preg_match('/<x-filament::input\s(.*?)\/>/s', $view, $input);

    expect(__('filament-tables::table.fields.search.placeholder'))->toBe('Search')
        ->and(__('filament-tables::table.fields.search.label'))->toBe('Search')
        ->and($html)->toContain('data-fin-protector-search')
        ->and($view)->toContain('<label x-bind:for="$id(\'input\')" class="fi-sr-only">{{ __(\'filament-tables::table.fields.search.label\') }}</label>')
        ->and($input[1] ?? '')->toContain('type="search"')
        ->and($input[1] ?? '')->toContain(':placeholder="__(\'filament-tables::table.fields.search.placeholder\')"')
        // The browser clears a search box by itself, on Escape or with its own button, and says so with this event.
        ->and($input[1] ?? '')->toContain('x-on:input.debounce.150ms="search($event.target.value)"')
        // The box sits inside the role form: without this, Enter would save the role.
        ->and($input[1] ?? '')->toContain('x-on:keydown.enter.prevent=""')
        // Nothing in the tree is bound to the server but the state, which the script writes.
        ->and($view)->not->toMatch('/wire:(model|click|change|keydown|input)/');
});

it('carries the two count lines as a template the script fills in, neither with a form that depends on a number', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    foreach (['plain' => 'count', 'shown' => 'count_shown'] as $kind => $line) {
        expect(__('fin-protector::editor.'.$line))->toContain(':selected', ':total')
            // The script fills the numbers in and has no plural rules.
            ->and(__('fin-protector::editor.'.$line))->not->toContain('|')
            ->and($html)->toContain('data-count="'.$kind.'">'.e(__('fin-protector::editor.'.$line)).'<');
    }

    expect(__('fin-protector::editor.count_shown'))->toContain(':shown')
        ->and(__('fin-protector::editor.count'))->not->toContain(':shown');
});

it('takes the two texts of a bulk link from Filament, in the reader\'s language', function (): void {
    app()->setLocale('de');
    FinProtector::forget();

    $select = __('filament-forms::components.checkbox_list.actions.select_all.label');
    $deselect = __('filament-forms::components.checkbox_list.actions.deselect_all.label');
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    expect($select)->not->toBe('Select all')
        ->and($deselect)->not->toBe('Deselect all')
        // A row's checkbox is named by the first, and every link keeps the width of the longer of the two.
        ->and($html)->toContain('<span class="fi-sr-only" data-select>'.e($select).'</span>')
        ->and($html)->toContain('aria-hidden="true">'.e($select).'</span>')
        ->and($html)->toContain('aria-hidden="true">'.e($deselect).'</span>')
        ->and($html)->not->toContain('Select all');
});

it('carries a template for every kind of line under a row, and one per mark with its label and its sentence', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    foreach (['description', 'class', 'shared', 'detail'] as $kind) {
        expect(substr_count($html, 'data-fin-protector-note="'.$kind.'"'))->toBe(1, $kind);
    }

    foreach (['none', 'none-strict', 'custom'] as $mark) {
        // Whatever Filament draws a badge with, the text inside the package's own template is the package's two lines.
        preg_match('/<template x-ref="mark-'.$mark.'">(.*?)<\/template>/s', $html, $template);

        expect(__('fin-protector::editor.marks.'.$mark.'.label'))->not->toStartWith('fin-protector::')
            ->and(__('fin-protector::editor.marks.'.$mark.'.text'))->not->toStartWith('fin-protector::')
            ->and($template[1] ?? '')->toContain('data-fin-protector-mark="'.$mark.'"')
            ->and(html_entity_decode(trim((string) preg_replace('/\s+/', ' ', strip_tags($template[1] ?? ''))), ENT_QUOTES))->toBe(__('fin-protector::editor.marks.'.$mark.'.label').' '.__('fin-protector::editor.marks.'.$mark.'.text'));
    }
});

it('says that nothing matches in a status line that is in the page from the start, with Filament\'s own sentence', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();

    preg_match('/<p[^>]*data-fin-protector-empty[^>]*>(.*?)<\/p>/s', $html, $line);

    expect($line[0] ?? '')->toContain('role="status"')
        ->and($line[0] ?? '')->toContain('aria-atomic="true"')
        ->and(trim(strip_tags($line[1] ?? '')))->toBe(__('filament-forms::components.select.no_search_results_message'));
});

it('offers the bulk link of the role, of a panel and of a group only where the script says it has a box to act on', function (): void {
    $view = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/partials/permission-tree.blade.php');

    foreach (['scopes.all', 'scopes.sections[sectionIndex]', 'scopes.groups[group.id]'] as $scope) {
        expect(substr_count($view, 'x-show="canAct('.$scope.')"'))->toBe(1, $scope)
            ->and(substr_count($view, 'x-on:click="bulk('.$scope.')"'))->toBe(1, $scope);
    }
});

it('names the bulk link of the whole role by the field\'s label, as each other link is named by its heading', function (): void {
    $html = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->html();
    $label = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()])->instance()->form->getFlatFields()['permissions']->getLabel();

    preg_match('/<span[^>]*data-fin-protector-field-name[^>]*>(.*?)<\/span>/s', $html, $name);

    expect((string) $label)->not->toBe('')
        ->and(trim($name[1] ?? ''))->toBe(e(strip_tags((string) $label)));
});

it('heads the developer\'s notice with the number of mistakes, and with a sentence of its own when there are none to count', function (array $custom, int $mistakes, string $heading): void {
    config()->set('app.debug', true);
    // Every class of the fixtures is left out, the one with a mistake in its declaration among them: what is left is what this test adds.
    config()->set('fin-protector.exclude', array_map(fn (EntityEntry $entry): string => $entry->entity->class, FinProtector::entities()));
    config()->set('fin-protector.custom', $custom);
    FinProtector::forget();

    $page = Livewire::test(EditRoleForm::class, ['record' => $this->role->getKey()]);

    expect($page->instance()->form->getFlatFields()['permissions']->getFindings())->toHaveCount($mistakes);

    $page->assertSeeHtml('data-fin-protector-notice="findings"')->assertSee($heading);
})->with([
    // Two keys that differ only by case are a collision and no mistake: the notice is there for the fix, with nothing to count.
    'none' => [['Export' => [], 'export' => []], 0, 'No mistakes in permission declarations (shown because debug is on)'],
    'one' => [['bad|key' => []], 1, '1 mistake in permission declarations (shown because debug is on)'],
    'two' => [['bad|key' => [], 'worse|key' => []], 2, '2 mistakes in permission declarations (shown because debug is on)'],
]);
