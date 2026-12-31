<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Facades\Filament;
use Filament\Panel;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Support\KeyRules;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * The permission that opens a panel: its key, where it was set, and whether
 * the panel asks for one at all. The plugin's accessPermission() wins over
 * the config's panels block, and with neither the key is built from the key
 * settings. Read for one panel, with no registry, so the user model's trait
 * can ask it on every request.
 *
 * A setting that cannot be read never opens a panel: the panel then asks
 * for its built key, and a pinned key that cannot be a permission name
 * gives a name no role can be given.
 */
final class PanelAccess
{
    public const EXPECTED = 'a permission name, or false';

    private const FIELDS = ['access'];

    /** @var array<string, array{key: string|null, name: string|null, source: string, refusal: string|null, problems: list<array{0: string, 1: string, 2: mixed}>}> by panel id */
    private array $read = [];

    /** @var mixed the package's config as it was when the settings were read */
    private mixed $settings = null;

    public function __construct(
        private readonly KeyBuilder $builder,
    ) {}

    /**
     * The key as the editor shows it and as its row is named. Null for a
     * panel that asks for none.
     */
    public function key(Panel $panel): ?string
    {
        return $this->of($panel)['key'];
    }

    /**
     * Whether the panel asks for no permission, by its own setting.
     */
    public function isOpen(Panel $panel): bool
    {
        return $this->of($panel)['source'] !== 'built' && $this->of($panel)['name'] === null;
    }

    /**
     * Whether the user holds the panel's permission, asked through the Gate
     * on the panel's guard: a super admin passes there, and a row that does
     * not exist is a no. A panel that asks for none lets everyone in.
     */
    public function allows(mixed $user, Panel $panel): bool
    {
        $name = $this->of($panel)['name'];

        if ($name === null) {
            return $this->isOpen($panel);
        }

        return $user instanceof Authorizable && $user->can($name, $panel->getAuthGuard());
    }

    /**
     * What one panel asks for. key is what the editor lists, name what the
     * Gate is asked: the two differ only where the key cannot be a
     * permission name, and then name is one no role can be given. source is
     * option, config or built. refusal says why the key cannot be a name.
     *
     * @return array{key: string|null, name: string|null, source: string, refusal: string|null, problems: list<array{0: string, 1: string, 2: mixed}>}
     */
    public function of(Panel $panel): array
    {
        $settings = config('fin-protector');

        if ($settings !== $this->settings) {
            $this->read = [];
            $this->settings = $settings;
        }

        return $this->read[$panel->getId()] ??= $this->read($panel);
    }

    /**
     * What is wrong with the panels block and with the plugins' option, for
     * the registry to report.
     *
     * @return list<Finding>
     */
    public function problems(): array
    {
        $findings = [];
        $panels = config('fin-protector.panels');
        $known = Filament::getPanels();

        if ($panels !== null && ! is_array($panels)) {
            $findings[] = new Finding(FindingType::InvalidValue, 'panels', ['layer' => 'config', 'field' => 'panels', 'expected' => 'array', 'given' => get_debug_type($panels)]);
        }

        foreach (is_array($panels) ? $panels : [] as $id => $entry) {
            if (! isset($known[$id])) {
                $findings[] = new Finding(FindingType::UnmatchedConfigEntry, (string) $id, ['key' => 'panels']);

                continue;
            }

            if (! is_array($entry)) {
                $findings[] = new Finding(FindingType::InvalidValue, (string) $id, ['layer' => 'config', 'field' => 'panels.'.$id, 'expected' => 'array', 'given' => get_debug_type($entry)], (string) $id);

                continue;
            }

            foreach (array_diff(array_map(strval(...), array_keys($entry)), self::FIELDS) as $field) {
                $findings[] = new Finding(FindingType::UnknownArgument, (string) $id, ['layer' => 'config', 'argument' => $field], (string) $id);
            }
        }

        foreach ($known as $id => $panel) {
            foreach ($this->of($panel)['problems'] as [$layer, $field, $given]) {
                $findings[] = new Finding(FindingType::InvalidValue, (string) $id, ['layer' => $layer, 'field' => $field, 'expected' => self::EXPECTED, 'given' => is_string($given) ? '"'.$given.'"' : get_debug_type($given)], (string) $id);
            }
        }

        return $findings;
    }

    /**
     * A name no role is given by the editor.
     */
    public static function closed(string $id): string
    {
        return Panel::class.'::'.$id.'::'.KeyBuilder::PANEL_ABILITY;
    }

    /**
     * @return array{key: string|null, name: string|null, source: string, refusal: string|null, problems: list<array{0: string, 1: string, 2: mixed}>}
     */
    private function read(Panel $panel): array
    {
        $id = $panel->getId();
        $problems = [];
        $option = FinProtectorPlugin::on($panel)?->getAccessPermission();
        $entry = config('fin-protector.panels');
        $entry = is_array($entry) ? ($entry[$id] ?? null) : null;
        $configured = is_array($entry) ? ($entry['access'] ?? null) : null;

        if ($configured !== null && $configured !== false && ! is_string($configured)) {
            $problems[] = ['config', 'panels.'.$id.'.access', $configured];
            $configured = null;
        }

        [$pinned, $source] = match (true) {
            $option !== null => [$option, 'option'],
            $configured !== null => [$configured, 'config'],
            default => [null, 'built'],
        };

        if ($pinned === false) {
            return ['key' => null, 'name' => null, 'source' => $source, 'refusal' => null, 'problems' => $problems];
        }

        $key = $pinned ?? $this->builder->panel($id);
        $refusal = KeyRules::refusal($key);

        // The two the registry gives no box for: spatie reads a number as an id, and an empty name is no name. A key it only warns of is asked as written.
        if (in_array($refusal, ['empty', 'digits'], true)) {
            if ($source !== 'built') {
                $problems[] = [$source, $source === 'option' ? 'accessPermission()' : 'panels.'.$id.'.access', $key];
            }

            return ['key' => null, 'name' => self::closed($id), 'source' => $source, 'refusal' => $refusal, 'problems' => $problems];
        }

        return ['key' => $key, 'name' => $key, 'source' => $source, 'refusal' => $refusal, 'problems' => $problems];
    }
}
