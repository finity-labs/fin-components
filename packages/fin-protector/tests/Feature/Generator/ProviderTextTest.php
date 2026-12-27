<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Generator\ProviderText;
use FinityLabs\FinProtector\Generator\Registration;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Support\Facades\Gate;

/**
 * The text of the provider the generator writes: a plain Laravel provider
 * whose boot() holds one call per registration, and nothing of the package.
 *
 * The text is held twice. As text: the whole file for two registrations,
 * byte for byte, and PHP's lint. And as Laravel reads it: written into a
 * host tree, loaded and registered in the test's own process, it makes the
 * Gate give the generated policy for a package's model.
 *
 * A tree's root namespace is used once, so a provider class of a tree can be
 * loaded here: no other test declares that class.
 */

/**
 * A plain policy with one method, as a file's text.
 */
function finProtectorProviderPolicy(string $class): string
{
    return finProtectorPolicyCode($class, "    public function viewAny(\$user): bool\n    {\n        return false;\n    }\n");
}

it('writes a plain provider: no docblock, no strict_types line, one call per registration on three lines, full names with a leading backslash', function (): void {
    $text = app(ProviderText::class)->newFile('App\\Providers\\ProtectorPolicyServiceProvider', [
        new Registration('Acme\\Media\\Models\\Media', 'App\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Due),
        new Registration('\\Spatie\\Permission\\Models\\Role', '\\App\\Policies\\Vendor\\LaravelPermission\\RolePolicy', RegistrationState::Due),
    ]);

    expect($text)->toBe(<<<'PHP'
        <?php

        namespace App\Providers;

        use Illuminate\Support\Facades\Gate;
        use Illuminate\Support\ServiceProvider;

        class ProtectorPolicyServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                Gate::policy(
                    \Acme\Media\Models\Media::class,
                    \App\Policies\Vendor\Media\MediaPolicy::class,
                );
                Gate::policy(
                    \Spatie\Permission\Models\Role::class,
                    \App\Policies\Vendor\LaravelPermission\RolePolicy::class,
                );
            }
        }

        PHP)
        ->and(finProtectorLint($text))->toBe('ok')
        ->and($text)->not->toContain('/**')
        ->and($text)->not->toContain('strict_types')
        ->and($text)->not->toContain('FinProtector')
        ->and($text)->not->toContain("\r");

    // The class's own name and namespace are the ones asked for, also with a leading backslash.
    $elsewhere = app(ProviderText::class)->newFile('\\Acme\\Shop\\Providers\\ProtectorPolicyServiceProvider', [
        new Registration('Acme\\Media\\Models\\Media', 'Acme\\Shop\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Due),
    ]);

    expect($elsewhere)->toStartWith("<?php\n\nnamespace Acme\\Shop\\Providers;\n\nuse Illuminate\\Support\\Facades\\Gate;\n")
        ->and($elsewhere)->toContain("\nclass ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n        Gate::policy(\n            \\Acme\\Media\\Models\\Media::class,\n            \\Acme\\Shop\\Policies\\Vendor\\Media\\MediaPolicy::class,\n        );\n    }\n}\n")
        ->and(finProtectorLint($elsewhere))->toBe('ok');
});

it('gives one call as a statement under the name the file has for the facade', function (): void {
    $line = new Registration('Acme\\Media\\Models\\Media', 'App\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Due);
    $text = app(ProviderText::class);

    // From column 0, four blanks a level, no line end after the semicolon: the editor indents it as the file indents.
    expect($text->call($line))->toBe("Gate::policy(\n    \\Acme\\Media\\Models\\Media::class,\n    \\App\\Policies\\Vendor\\Media\\MediaPolicy::class,\n);")
        ->and($text->call($line, 'G'))->toBe("G::policy(\n    \\Acme\\Media\\Models\\Media::class,\n    \\App\\Policies\\Vendor\\Media\\MediaPolicy::class,\n);")
        ->and($text->call($line, '\\Illuminate\\Support\\Facades\\Gate'))->toStartWith("\\Illuminate\\Support\\Facades\\Gate::policy(\n")
        // A name given with a leading backslash is written with one.
        ->and($text->call(new Registration('\\Acme\\Media\\Models\\Media', '\\App\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Due)))->toBe($text->call($line));
});

it('makes Laravel give the generated policy for a package\'s model once the provider is registered', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');
    $video = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Video');
    $mediaPolicy = $tree->root.'Policies\\Vendor\\Media\\MediaPolicy';
    $videoPolicy = $tree->root.'Policies\\Vendor\\Media\\VideoPolicy';

    $tree->policy('Policies\\Vendor\\Media\\MediaPolicy', finProtectorProviderPolicy($mediaPolicy));
    $tree->policy('Policies\\Vendor\\Media\\VideoPolicy', finProtectorProviderPolicy($videoPolicy));

    // Laravel's naming rule never reaches Policies\Vendor.
    expect(Gate::getPolicyFor($media))->toBeNull()
        ->and(Gate::getPolicyFor($video))->toBeNull();

    $text = app(ProviderText::class)->newFile($tree->providerClass(), [
        new Registration($media, $mediaPolicy, RegistrationState::Due),
        new Registration($video, $videoPolicy, RegistrationState::Due),
    ]);

    $file = $tree->provider($text);

    expect(finProtectorLint($text))->toBe('ok');

    require_once $file;

    app()->register($tree->providerClass());

    expect(Gate::getPolicyFor($media))->toBeInstanceOf($mediaPolicy)
        ->and(Gate::getPolicyFor($video))->toBeInstanceOf($videoPolicy)
        ->and(Gate::policies()[$media] ?? null)->toBe($mediaPolicy)
        ->and(app()->getLoadedProviders())->toHaveKey($tree->providerClass());
});

it('spells the model as its class is declared, whatever case the config writes it in', function (): void {
    $tree = HostTree::make();
    $media = $tree->packageModel('acme/media', "Acme{$tree->id}\\Media\\", 'Models\\Media');

    $tree->resource($media, only: ['viewAny']);

    $plan = finProtectorPlanFor($tree, $media);

    expect($plan->action)->toBe(PlanAction::Create)
        ->and(class_exists($media))->toBeTrue();

    // The host's config names the model in lower case: PHP takes that for the same class, and the Gate takes it for another name.
    $configured = strtolower($media);

    expect($configured)->not->toBe($media);

    $registration = app(RegistrationPlanner::class)->plan([$plan->with(model: $configured)]);

    expect($registration->registrations)->toHaveCount(1)
        ->and($registration->registrations[0]->model)->toBe($media)
        ->and($registration->registrations[0]->policy)->toBe($plan->policy)
        ->and($registration->of($configured))->toBe($registration->registrations[0])
        ->and($registration->providerResult)->toBe(app(ProviderText::class)->newFile($tree->providerClass(), $registration->registrations))
        ->and($registration->providerResult)->toContain("            \\{$media}::class,\n")
        ->and($registration->providerResult)->not->toContain($configured);

    // As Laravel reads it: the policy written, the provider registered, and the Gate gives the policy for the model.
    $tree->file(substr((string) $plan->file, strlen($tree->path()) + 1), (string) $plan->result);

    require_once $tree->provider((string) $registration->providerResult);

    app()->register($tree->providerClass());

    expect(Gate::getPolicyFor($media))->toBeInstanceOf((string) $plan->policy);
});
