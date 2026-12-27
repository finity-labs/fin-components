<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Support\Text;

/**
 * The findings a developer has looked at and wants so, from the block
 * check.accept of the config: a list of subjects per type. It marks each
 * finding an entry names, and says of an entry that names nothing found, or
 * that is written wrong, that it does. Both are findings, never an exception.
 *
 * Only the check reads the list. The config is read each time it is asked.
 */
final class AcceptList
{
    private const PLACE = 'check.accept';

    private const NOT_KNOWN = 'is not known, so nothing under it is read';

    private const MOVE_IT = 'move it under check.accept in config/fin-protector.php';

    private const MOVE_TO_THE_TYPE = 'move its entries to %s under check.accept in config/fin-protector.php';

    private const MOVE_THE_ENTRIES = 'move its entries under check.accept in config/fin-protector.php, or remove it';

    private const REMOVE_THE_KEY = 'remove it from check in config/fin-protector.php';

    private const NAME_IT_ACCEPT = 'correct the name to accept in config/fin-protector.php, or remove it';

    private const NO_ARRAY = '%s is no array, so no entry is read';

    private const NO_TYPE = 'an entry names no type';

    private const WRITE_IT_AS = 'write it as \'accept\' => [\'<type>\' => [\'<subject>\']] in config/fin-protector.php';

    private const UNKNOWN_TYPE = 'is no type of a finding';

    private const CORRECT_THE_NAME = 'correct the name under check.accept in config/fin-protector.php';

    private const IS_A_NOTE = 'is a note, which never fails a run';

    private const CANNOT_BE_ACCEPTED = 'cannot be accepted';

    private const REMOVE_IT = 'remove it from check.accept in config/fin-protector.php';

    private const NO_LIST = 'its value is no list of subjects';

    private const WRITE_A_LIST = 'write the subjects as a list';

    private const NO_TEXT = 'its subject %d is no text';

    private const WRITE_THE_SUBJECT = 'write the subject as check prints it, or remove it';

    private const NAMES_NOTHING = 'names nothing that was found';

    private const REMOVE_THE_ENTRY = 'remove the entry from check.accept in config/fin-protector.php';

    /**
     * The findings in the order given, the accepted ones marked, and after
     * them what is wrong with the list: its mistakes, then the entries that
     * name nothing found. Where the rows were not read, an entry of a type
     * only the rows can show is not judged.
     *
     * @param  list<CheckFinding>  $findings
     *
     * @return list<CheckFinding>
     */
    public function apply(array $findings, bool $rowsSkipped): array
    {
        ['entries' => $entries, 'mistakes' => $mistakes] = $this->read();

        $named = [];

        foreach ($findings as $place => $finding) {
            foreach ($entries as $number => $entry) {
                // Every entry is asked: two spellings of one subject both name it.
                if ($entry['type'] === $finding->type && self::names($entry['subject'], $finding)) {
                    $findings[$place] = $finding->with(accepted: true);
                    $named[$number] = true;
                }
            }
        }

        $unmatched = [];

        foreach ($entries as $number => $entry) {
            if (! isset($named[$number]) && ! ($rowsSkipped && $entry['type']->needsRows())) {
                $unmatched[] = new CheckFinding(
                    CheckType::UnmatchedAcceptEntry,
                    $entry['type']->value.': '.$entry['subject'],
                    self::NAMES_NOTHING,
                    self::REMOVE_THE_ENTRY,
                );
            }
        }

        return [...$findings, ...$mistakes, ...$unmatched];
    }

    /**
     * The entries that can be read, and a finding for each that cannot. A
     * block that is missing, null or empty has neither: a config published
     * or cached before the block existed is no mistake. A key beside accept
     * is one: what stands under it accepts nothing. Its way out never makes
     * a second key of one name, of which PHP would keep the last alone.
     *
     * @return array{entries: list<array{type: CheckType, subject: string}>, mistakes: list<CheckFinding>}
     */
    private function read(): array
    {
        $check = config('fin-protector.check') ?? [];

        if (! is_array($check)) {
            return ['entries' => [], 'mistakes' => [self::mistake(self::PLACE, sprintf(self::NO_ARRAY, 'check'), self::WRITE_IT_AS)]];
        }

        $entries = $mistakes = [];
        $accept = $check['accept'] ?? [];
        $hasAccept = array_key_exists('accept', $check);

        foreach (array_keys($check) as $key) {
            if ($key === 'accept') {
                continue;
            }

            $type = CheckType::tryFrom((string) $key);

            if (is_int($key) || $type?->canBeAccepted() === false) {
                $wayOut = self::REMOVE_THE_KEY;
            } elseif ($type !== null) {
                $wayOut = is_array($accept) && array_key_exists($key, $accept) ? sprintf(self::MOVE_TO_THE_TYPE, $key) : self::MOVE_IT;
            } else {
                $wayOut = $hasAccept ? self::MOVE_THE_ENTRIES : self::NAME_IT_ACCEPT;
                // The first one takes the name.
                $hasAccept = true;
            }

            $mistakes[] = self::mistake('check.'.$key, self::NOT_KNOWN, $wayOut);
        }

        if (! is_array($accept)) {
            return ['entries' => [], 'mistakes' => [...$mistakes, self::mistake(self::PLACE, sprintf(self::NO_ARRAY, self::PLACE), self::WRITE_IT_AS)]];
        }

        foreach ($accept as $name => $subjects) {
            if (is_int($name) || $name === '') {
                $bare = is_int($name) && is_string($subjects) ? ' ('.Text::oneLine($subjects).')' : '';
                $mistakes[] = self::mistake(self::PLACE, self::NO_TYPE.$bare, self::WRITE_IT_AS);

                continue;
            }

            $type = CheckType::tryFrom($name);

            if ($type === null) {
                $mistakes[] = self::mistake($name, self::UNKNOWN_TYPE, self::CORRECT_THE_NAME);

                continue;
            }

            $wrong = match (true) {
                $type->level() === CheckLevel::Note => [self::IS_A_NOTE, self::REMOVE_IT],
                ! $type->canBeAccepted() => [self::CANNOT_BE_ACCEPTED, self::REMOVE_IT],
                $subjects !== null && ! is_array($subjects) => [self::NO_LIST, self::WRITE_A_LIST],
                default => null,
            };

            if ($wrong !== null) {
                $mistakes[] = self::mistake($name, ...$wrong);

                continue;
            }

            foreach (array_values((array) $subjects) as $number => $subject) {
                if (! is_string($subject) || $subject === '') {
                    $mistakes[] = self::mistake($name, sprintf(self::NO_TEXT, $number + 1), self::WRITE_THE_SUBJECT);

                    continue;
                }

                $entries[] = ['type' => $type, 'subject' => $subject];
            }
        }

        return ['entries' => $entries, 'mistakes' => $mistakes];
    }

    /**
     * Whether an entry of the finding's type names the finding. A leading
     * backslash is dropped, a class name is compared without regard to case,
     * as PHP does, and everything else exactly: two keys that differ only in
     * case are two keys. A collision of such keys is named by any of them.
     */
    private static function names(string $entry, CheckFinding $finding): bool
    {
        $entry = ltrim($entry, '\\');
        $subject = ltrim($finding->subject, '\\');

        if ($entry === $subject) {
            return true;
        }

        if ($finding->type === CheckType::CaseOnly) {
            // As the registry finds them.
            return mb_strtolower($entry) === mb_strtolower($subject);
        }

        [$class, $ability] = self::parts($subject);
        [$entryClass, $entryAbility] = self::parts($entry);

        $isClass = str_contains($class, '\\') || ($finding->model !== null && $class === ltrim($finding->model, '\\'));

        return $isClass && $ability === $entryAbility && strtolower($class) === strtolower($entryClass);
    }

    /**
     * A subject as its class and what follows it: "::publish" for a model's
     * ability, and nothing where the class stands alone.
     *
     * @return array{0: string, 1: string}
     */
    private static function parts(string $subject): array
    {
        $class = strstr($subject, '::', true);

        return $class === false ? [$subject, ''] : [$class, substr($subject, strlen($class))];
    }

    private static function mistake(string $subject, string $text, string $wayOut): CheckFinding
    {
        return new CheckFinding(CheckType::InvalidAcceptEntry, $subject, $text, $wayOut);
    }
}
