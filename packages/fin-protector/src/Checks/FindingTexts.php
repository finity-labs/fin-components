<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Support\Text;
use Stringable;

/**
 * The words for what the registry collects: for each mistake in a declaration
 * or in the config, and for each permission claimed twice, what is wrong and
 * what settles it.
 *
 * A text does not name its subject, which stands on the line before it. A
 * detail that is missing leaves its clause out, and one that is no text is
 * printed as well as it can be: a discovery class of the host's can hand over
 * anything, and nothing here throws.
 */
final class FindingTexts
{
    private const CONFIG = 'config/fin-protector.php';

    /** What a key is pinned with, on a class or for it. */
    private const PIN = 'with key: or keys: on its attribute or under overrides in the config';

    /**
     * @return array{text: string, wayOut: string}
     */
    public function ofFinding(Finding $finding): array
    {
        $details = array_map(self::written(...), $finding->details);
        $details['message'] = rtrim($details['message'] ?? '', '. ');

        [$text, $wayOut] = match ($finding->type) {
            FindingType::UnknownArgument => $this->unknownArgument($details),
            FindingType::RepeatedAttribute => [
                'the attribute stands more than once'.self::clause(' on ', $details, 'on'),
                'keep one attribute',
            ],
            FindingType::UnreadableAttribute => [
                'the attribute'.self::clause(' on ', $details, 'on').' could not be read'.self::clause(': ', $details, 'message'),
                'correct the attribute\'s arguments',
            ],
            FindingType::MethodNotCallable => $this->methodNotCallable($details),
            FindingType::MethodFailed => [
                self::method($details).' threw'.self::clause(': ', $details, 'message'),
                'correct the method',
            ],
            FindingType::InvalidValue => $this->invalidValue($details),
            FindingType::UnknownAbility => $this->unknownAbility($details),
            FindingType::IneffectiveField => $this->ineffectiveField($details),
            FindingType::MisplacedDeclaration => [
                'a declaration on a resource\'s page is not read'.self::clause(' (its resource is ', $details, 'resource', ')'),
                'move the declaration to the resource',
            ],
            FindingType::ModelNotFound => [
                'its model'.self::clause(' ', $details, 'model').' does not exist',
                'correct the resource\'s model',
            ],
            FindingType::ClassFailed => $this->classFailed($details, $finding->subject === $finding->panel),
            FindingType::PluginFailed => $this->pluginFailed($details),
            FindingType::UnmatchedConfigEntry => [
                'the entry'.self::clause(' under ', $details, 'key').' in '.self::CONFIG.' matches nothing',
                'remove the entry, or correct the name',
            ],
            FindingType::UnsafeKey => $this->unsafeKey($details),
            FindingType::ResolverFailed => $this->resolverFailed($details),
        };

        return self::sentences($text, $wayOut);
    }

    /**
     * @return array{text: string, wayOut: string}
     */
    public function ofCollision(Collision $collision): array
    {
        $keys = implode(', ', $collision->keys);
        $sources = implode(', ', $collision->sources);

        [$text, $wayOut] = match ($collision->type) {
            CollisionType::SameKey => [
                'built by '.count($collision->sources).' sources: '.$sources,
                'pin a key of its own on one of them, '.self::PIN,
            ],
            CollisionType::CaseOnly => [
                $keys.' differ only in case ('.$sources.')',
                'pin one spelling on both, or another key on one of them, '.self::PIN,
            ],
            CollisionType::AbilityName => [
                'the key is the name of an ability'.($collision->models === [] ? '' : ' of '.implode(', ', $collision->models))
                    .', so holding it answers that policy check ('.$sources.')',
                'pin a key that is no ability\'s name on its source, '.self::PIN,
            ],
        };

        // A custom permission has no attribute and no entry under overrides: its key is the name it is listed under.
        foreach ($collision->sources as $source) {
            if ($source === 'config' || str_starts_with($source, 'plugin:')) {
                $wayOut .= ', or rename the custom key';

                break;
            }
        }

        return self::sentences($text, $wayOut);
    }

    /**
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function unknownArgument(array $details): array
    {
        $argument = self::clause(', ', $details, 'argument');

        return match ($details['layer'] ?? '') {
            'config' => [
                'its entry in '.self::CONFIG.' has a field the package does not know'.$argument,
                'remove the field from '.self::CONFIG,
            ],
            'plugin' => [
                'the plugin'.self::clause(' ', $details, 'plugin').' hands over a field the package does not know'.$argument,
                'remove the field from what the plugin hands over',
            ],
            default => [
                'the attribute has an argument the package does not know'.$argument,
                'remove it from the attribute',
            ],
        };
    }

    /**
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function methodNotCallable(array $details): array
    {
        $why = ($details['reason'] ?? '') === 'requires parameters'
            ? ', it requires parameters'
            : self::clause(', it is ', $details, 'reason');

        return [self::method($details).' was not called'.$why, 'make it a public static method that takes no argument'];
    }

    /**
     * On the class a field comes from the attribute or from the method of
     * that field, and the finding does not say which.
     *
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function invalidValue(array $details): array
    {
        $field = $details['field'] ?? '';
        $named = $field === '' ? 'a value' : $field;

        [$where, $wayOut] = match ($details['layer'] ?? '') {
            'config' => [
                $field === '' ? 'its overrides entry in '.self::CONFIG : $field.' in '.self::CONFIG,
                'correct '.self::CONFIG,
            ],
            'plugin' => [
                $named.' from the plugin'.self::clause(' ', $details, 'plugin'),
                'correct what the plugin hands over',
            ],
            'option' => [
                $named.' on the plugin in the panel provider',
                'correct the call on the plugin',
            ],
            'discovery' => [
                $named.' from the discovery class',
                'correct the discovery class under resolvers in '.self::CONFIG,
            ],
            default => [
                $named.' in the attribute'.($field === '' ? '' : ' or from '.self::getter($field)),
                'correct the attribute or the method',
            ],
        };

        return [
            $where.': '.(($details['expected'] ?? '') === '' ? 'not a value the package can read' : 'expected '.$details['expected'])
                .self::clause(', got ', $details, 'given')
                .self::clause(' for ', $details, 'ability'),
            $wayOut,
        ];
    }

    /**
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function unknownAbility(array $details): array
    {
        $field = ($details['field'] ?? '') === '' ? 'the declaration' : $details['field'];
        $ability = $details['ability'] ?? '';

        return [
            $field.' names '.($ability === '' ? 'something that' : $ability.', which').' is not an ability of this class',
            'remove it from '.$field.', or add the ability with add'.self::place($details),
        ];
    }

    /**
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function ineffectiveField(array $details): array
    {
        $field = $details['field'] ?? '';
        $named = $field === '' ? 'a field' : $field;
        $method = $field === '' || ($details['layer'] ?? '') === 'config' ? '' : ', or '.self::getter($field);

        return [$named.' does nothing here', 'remove '.($field === '' ? 'the field' : $field).self::place($details).$method];
    }

    /**
     * What the class was not checked for is said where a question that lists
     * something failed. A single answer that failed, a label or a key, leaves
     * the class listed and checked.
     *
     * @param  array<string, string>  $details
     * @param  bool  $isPanel  the subject is a panel, whose own list of widgets failed
     *
     * @return array{0: string, 1: string}
     */
    private function classFailed(array $details, bool $isPanel): array
    {
        $method = $details['method'] ?? '';
        $message = self::clause(': ', $details, 'message');

        if ($method === '') {
            return ['the class could not be loaded and was not checked'.$message, 'mend the class'];
        }

        $missing = match ($method) {
            'getPages' => ', so not all its pages were checked',
            'getWidgets', 'getHeaderWidgets', 'getFooterWidgets' => ', so not all its widgets were checked',
            'getModel' => ', so its policy was not checked',
            default => '',
        };

        $wayOut = match (true) {
            $isPanel => 'mend the widget of the panel that fails',
            $method === 'policy' => 'mend the policy of its model',
            // Nothing need be wrong with it: it is asked of a page nobody opened.
            in_array($method, ['getHeaderWidgets', 'getFooterWidgets'], true) => 'let '.$method.' answer without a record and a user, or accept the finding',
            $method === 'customLabel' => 'mend customLabel of the label class under resolvers in '.self::CONFIG,
            default => 'mend '.$method.' of the class',
        };

        return [$method.' could not be asked'.$missing.$message, $wayOut];
    }

    /**
     * One entry that is no permission costs that entry alone, so the text
     * says so.
     *
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function pluginFailed(array $details): array
    {
        $reason = $details['reason'] ?? '';
        $entry = self::clause(' (', $details, 'entry', ')');

        $why = match (true) {
            $reason === '' => '',
            $entry !== '' => ', '.$reason,
            $reason === 'not callable' => ', getCustomPermissions() is not callable',
            default => ', getCustomPermissions() '.$reason,
        };

        return [
            ($entry === '' ? 'the plugin\'s permissions' : 'one of the plugin\'s permissions').' could not be read'.$why.self::clause(': ', $details, 'message').$entry,
            'correct what the plugin hands over',
        ];
    }

    /**
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function unsafeKey(array $details): array
    {
        $of = 'the key'.self::clause(' of ', $details, 'ability');
        $sources = self::clause(' (from ', $details, 'sources', ')');
        $pin = 'pin a key with key: or keys: on the attribute, or under overrides in '.self::CONFIG;
        $another = 'pin another key with key: or keys: on the attribute or under overrides in '.self::CONFIG.', or rename the custom key';

        return match ($details['reason'] ?? '') {
            'empty' => [$of.' came out empty, so it gets no row', $pin],
            'digits' => [$of.self::clause(', ', $details, 'key', ',').' is made of digits only, so it gets no row', $pin],
            'character' => ['the key holds '.(($details['character'] ?? '') === '' ? 'a character' : $details['character'].',').' which a permission name cannot hold, so it gets no row'.$sources, $another],
            'length' => ['the key is longer than '.(($details['limit'] ?? '') === '' ? 'a permission name can be' : $details['limit'].' characters').', so it gets no row'.$sources, $another],
            default => [$of.' cannot be a permission name, so it gets no row'.$sources, $another],
        };
    }

    /**
     * @param  array<string, string>  $details
     *
     * @return array{0: string, 1: string}
     */
    private function resolverFailed(array $details): array
    {
        $class = $details['class'] ?? '';
        $message = $details['message'] ?? '';

        if ($class === '') {
            return [
                $message === '' ? 'the discovery class handed over something the package cannot use' : $message,
                'correct the discovery class under resolvers in '.self::CONFIG,
            ];
        }

        return [
            $class.' could not be used'.self::clause(': ', $details, 'message').self::clause(' (expected ', $details, 'expected', ')'),
            'correct the class under resolvers in '.self::CONFIG,
        ];
    }

    /**
     * Where a field of the declaration stands, for a way out.
     *
     * @param  array<string, string>  $details
     */
    private static function place(array $details): string
    {
        return ($details['layer'] ?? '') === 'config' ? ' in its overrides entry in '.self::CONFIG : ' on the attribute';
    }

    /**
     * @param  array<string, string>  $details
     */
    private static function method(array $details): string
    {
        return ($details['method'] ?? '') === '' ? 'a permission method' : $details['method'].'()';
    }

    /**
     * The method a class can give a field with, in place of the attribute.
     */
    private static function getter(string $field): string
    {
        return 'getPermission'.ucfirst($field).'()';
    }

    /**
     * A detail with the words around it, or nothing where it is missing.
     *
     * @param  array<string, string>  $details
     */
    private static function clause(string $before, array $details, string $name, string $after = ''): string
    {
        $detail = $details[$name] ?? '';

        return $detail === '' ? '' : $before.$detail.$after;
    }

    /**
     * A detail as text, on one line.
     */
    private static function written(mixed $detail): string
    {
        return match (true) {
            $detail === null => '',
            is_array($detail) => implode(', ', array_filter(array_map(self::written(...), $detail), static fn (string $part): bool => $part !== '')),
            is_bool($detail) => $detail ? 'true' : 'false',
            is_scalar($detail), $detail instanceof Stringable => Text::oneLine((string) $detail),
            default => get_debug_type($detail),
        };
    }

    /**
     * Each on one line and with no full stop at its end.
     *
     * @return array{text: string, wayOut: string}
     */
    private static function sentences(string $text, string $wayOut): array
    {
        return ['text' => rtrim(Text::oneLine($text), '.'), 'wayOut' => rtrim(Text::oneLine($wayOut), '.')];
    }
}
