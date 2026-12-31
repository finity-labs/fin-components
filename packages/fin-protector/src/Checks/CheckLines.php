<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;

/**
 * A result of the check as the lines a run prints, and its closing line.
 * Plain text in English: nothing is written here and no console is asked.
 *
 * A line has two columns. The left one is the level and the subject, which
 * is what an entry of the accept list names. The right one is what is wrong,
 * then what settles it. Two things take one line for many on a plain run:
 * the keys with no row, by guard, and the notes, by kind. A run that asks
 * for more has a line for each of them, and one for each accepted finding.
 *
 * The findings are printed in the order the result holds them.
 */
final class CheckLines
{
    /** The first word of a line, as wide as the widest level. */
    private const LEFT = '%-7s  %s';

    private const SKIPPED = 'Skipped';

    /** One letter wider than a level, so one blank keeps the subjects in one column. */
    private const ACCEPTED = 'Accepted %s';

    private const NOT_RUN = '%s: the row checks did not run';

    /** The keys of one guard that have no row: for one key, and for more. */
    private const WITHOUT_ROW = ['%d key has no row', '%d keys have no row'];

    private const NOTHING_FOUND = 'Nothing found.';

    private const ROWS_SKIPPED = ' Row checks skipped.';

    /**
     * The lines above the closing line, in print order: a pair is a line in
     * two columns, a string is a plain line.
     *
     * @return list<array{left: string, right: string}|string>
     */
    public function lines(CheckResult $result, bool $verbose): array
    {
        $open = array_values(array_filter($result->findings, static fn (CheckFinding $finding): bool => ! $finding->accepted));
        $of = static fn (CheckLevel $level): array => array_values(array_filter($open, static fn (CheckFinding $finding): bool => $finding->level() === $level));

        return [
            ...array_map($this->line(...), $of(CheckLevel::Error)),
            ...$this->warnings($of(CheckLevel::Warning), $verbose),
            ...array_map(static fn (array $part): array => [
                'left' => sprintf(self::LEFT, self::SKIPPED, $part['part']),
                'right' => sprintf(self::NOT_RUN, $part['reason']),
            ], $result->skipped),
            ...($verbose ? array_map($this->note(...), $of(CheckLevel::Note)) : $this->kinds($of(CheckLevel::Note))),
            ...($verbose ? $this->accepted($result) : []),
        ];
    }

    /**
     * The closing line: the count, or that nothing was found. The number of
     * notes is the number of their kinds, which is how many lines a plain
     * run has for them.
     */
    public function closing(CheckResult $result): string
    {
        if ($result->isEmpty()) {
            return self::NOTHING_FOUND;
        }

        return self::counted($result->errors(), '%d error', '%d errors')
            .', '.self::counted($result->warnings(), '%d warning', '%d warnings')
            .', '.self::counted($result->notes(), '%d note', '%d notes').'.'
            .($result->accepted() > 0 ? sprintf(' %d accepted.', $result->accepted()) : '')
            .($result->skipped !== [] ? self::ROWS_SKIPPED : '');
    }

    /**
     * An error or a warning.
     *
     * @return array{left: string, right: string}
     */
    private function line(CheckFinding $finding): array
    {
        return [
            'left' => sprintf(self::LEFT, $finding->level()->word(), self::subject($finding)),
            'right' => $finding->text.($finding->wayOut === '' ? '' : ': '.$finding->wayOut),
        ];
    }

    /**
     * The warnings, with the keys that have no row on one line per guard
     * where the first of them stands, or on a line each.
     *
     * @param  list<CheckFinding>  $findings
     *
     * @return list<array{left: string, right: string}>
     */
    private function warnings(array $findings, bool $verbose): array
    {
        $lines = [];
        $byGuard = [];

        foreach ($findings as $finding) {
            if ($verbose || $finding->type !== CheckType::NoRow) {
                $lines[] = [$this->line($finding)];

                continue;
            }

            if ($byGuard === []) {
                $place = count($lines);
                $lines[] = [];
            }

            $byGuard[(string) $finding->guard][] = $finding;
        }

        if (isset($place)) {
            ksort($byGuard, SORT_STRING);

            foreach ($byGuard as $guard => $keys) {
                $lines[$place][] = [
                    'left' => sprintf(self::LEFT, CheckLevel::Warning->word(), self::whole((string) $guard)),
                    'right' => self::counted(count($keys), ...self::WITHOUT_ROW).': '.$keys[0]->wayOut,
                ];
            }
        }

        return array_merge(...$lines);
    }

    /**
     * One plain line per kind of note that is there.
     *
     * @param  list<CheckFinding>  $notes
     *
     * @return list<string>
     */
    private function kinds(array $notes): array
    {
        $lines = [];

        // The kinds stand in the enum's order.
        foreach (CheckType::cases() as $type) {
            $ofType = array_filter($notes, static fn (CheckFinding $note): bool => $note->type === $type);

            if ($ofType !== []) {
                $lines[] = sprintf(self::LEFT, CheckLevel::Note->word(), $this->kind($type, $ofType));
            }
        }

        return $lines;
    }

    /**
     * What a plain run says of the notes of one kind.
     *
     * @param  non-empty-array<int, CheckFinding>  $notes
     */
    private function kind(CheckType $type, array $notes): string
    {
        $count = count($notes);
        $held = count(array_filter($notes, static fn (CheckFinding $note): bool => ($note->roles ?? 0) > 0));

        return match ($type) {
            CheckType::CustomRule => self::counted($count, '%d policy method that does not check its key', '%d policy methods that do not check their key'),
            CheckType::OwnCheck => self::counted($count, '%d page or widget with a check of its own that does not name its key', '%d pages and widgets with a check of their own that does not name their key'),
            CheckType::UndeclaredRow => self::counted($count, '%d row that nothing declares', '%d rows that nothing declares')
                .sprintf(', %d held by a role: list a key under custom in config/fin-protector.php to declare it', $held),
            CheckType::UnheldKey => self::counted($count, '%d key that no role holds', '%d keys that no role holds'),
            CheckType::UnusedPolicyFile => self::counted($count, '%d policy file in force for no model', '%d policy files in force for no model'),
            CheckType::PanelOpen => self::counted($count, '%d panel that asks for no access permission', '%d panels that ask for no access permission'),
            // A kind added later has a line before it has words of its own.
            default => $count.' '.$type->value,
        };
    }

    /**
     * One note on a line of its own: its text is the whole right column.
     *
     * @return array{left: string, right: string}
     */
    private function note(CheckFinding $note): array
    {
        return ['left' => sprintf(self::LEFT, $note->level()->word(), self::subject($note)), 'right' => $note->text];
    }

    /**
     * What the config accepts. The type stands on the line, because an entry
     * of the list names it.
     *
     * @return list<array{left: string, right: string}>
     */
    private function accepted(CheckResult $result): array
    {
        return array_values(array_map(static fn (CheckFinding $finding): array => [
            'left' => sprintf(self::ACCEPTED, self::whole($finding->subject)),
            'right' => $finding->type->value.': '.$finding->text,
        ], array_filter($result->findings, static fn (CheckFinding $finding): bool => $finding->accepted)));
    }

    /**
     * What a finding is about, as the left column ends on it. A key with no
     * row and a note about a row have the guard behind the name.
     */
    private static function subject(CheckFinding $finding): string
    {
        $withGuard = $finding->guard !== null && ($finding->type === CheckType::NoRow || $finding->level() === CheckLevel::Note);

        return $withGuard ? "{$finding->subject} [{$finding->guard}]" : self::whole($finding->subject);
    }

    /**
     * A name at the end of the left column. The console's two-column line
     * drops a mark that ends it, so a name that ends in one is quoted.
     */
    private static function whole(string $name): string
    {
        return in_array(substr($name, -1), ['.', '?', '!', ':'], true) ? "'{$name}'" : $name;
    }

    private static function counted(int $count, string $one, string $more): string
    {
        return sprintf($count === 1 ? $one : $more, $count);
    }
}
