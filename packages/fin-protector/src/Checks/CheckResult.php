<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Checks;

use FinityLabs\FinProtector\Enums\CheckLevel;

/**
 * What one run of the check found, what it could not look at, and what that
 * comes to: the four numbers of its closing line and its exit code.
 */
final class CheckResult
{
    /** The one part of a run that can be skipped: everything read from the permission rows. */
    public const ROWS = 'rows';

    /**
     * The version of the array toArray() gives. It goes up when a key is
     * taken away or comes to mean something else. A key that is added
     * leaves it as it is.
     */
    public const VERSION = 1;

    /**
     * @param  list<CheckFinding>  $findings  in the order they are printed: inOrder() makes it
     * @param  list<array{part: string, reason: string}>  $skipped
     */
    public function __construct(
        public readonly array $findings,
        public readonly array $skipped = [],
    ) {}

    /**
     * The findings in the order they are printed: the worst level first, then
     * by subject, by the type's name and by guard. The three are compared as
     * bytes, so two machines print one order. An accepted finding keeps its
     * place.
     *
     * @param  list<CheckFinding>  $findings
     *
     * @return list<CheckFinding>
     */
    public static function inOrder(array $findings): array
    {
        $rank = static fn (CheckFinding $finding): int => (int) array_search($finding->level(), CheckLevel::cases(), true);

        usort($findings, static fn (CheckFinding $one, CheckFinding $other): int => ($rank($one) <=> $rank($other))
            ?: strcmp($one->subject, $other->subject)
            ?: strcmp($one->type->value, $other->type->value)
            ?: strcmp($one->guard ?? '', $other->guard ?? ''));

        return $findings;
    }

    /**
     * The errors that are not accepted.
     */
    public function errors(): int
    {
        return $this->open(CheckLevel::Error);
    }

    /**
     * The warnings that are not accepted.
     */
    public function warnings(): int
    {
        return $this->open(CheckLevel::Warning);
    }

    /**
     * How many kinds of note there are, which is how many lines they take on
     * a plain run. How many notes a kind has stands on its line.
     */
    public function notes(): int
    {
        $kinds = [];

        foreach ($this->findings as $finding) {
            if ($finding->level() === CheckLevel::Note) {
                $kinds[$finding->type->value] = true;
            }
        }

        return count($kinds);
    }

    public function accepted(): int
    {
        return count(array_filter($this->findings, static fn (CheckFinding $finding): bool => $finding->accepted));
    }

    /**
     * 1 where an error is open. A strict run also asks for no open warning
     * and for nothing left unread.
     */
    public function exitCode(bool $strict): int
    {
        if ($this->errors() > 0) {
            return 1;
        }

        return $strict && ($this->warnings() > 0 || $this->skipped !== []) ? 1 : 0;
    }

    /**
     * Whether nothing at all was found, accepted findings included, and
     * nothing was skipped.
     */
    public function isEmpty(): bool
    {
        return $this->findings === [] && $this->skipped === [];
    }

    /**
     * The result for a machine: the four numbers of the closing line, what
     * was skipped, and every finding on its own in print order, the notes
     * and the accepted ones among them. The keys and their order are
     * public.
     *
     * @return array{version: int, errors: int, warnings: int, notes: int, accepted: int, skipped: list<array{part: string, reason: string}>, findings: list<array{level: string, type: string, subject: string, guard: string|null, file: string|null, text: string, way_out: string, accepted: bool, count: int|null}>}
     */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'errors' => $this->errors(),
            'warnings' => $this->warnings(),
            'notes' => $this->notes(),
            'accepted' => $this->accepted(),
            'skipped' => $this->skipped,
            'findings' => array_map(static fn (CheckFinding $finding): array => [
                'level' => $finding->level()->value,
                'type' => $finding->type->value,
                'subject' => $finding->subject,
                'guard' => $finding->guard,
                'file' => $finding->file,
                'text' => $finding->text,
                'way_out' => $finding->wayOut,
                'accepted' => $finding->accepted,
                'count' => $finding->count,
            ], $this->findings),
        ];
    }

    private function open(CheckLevel $level): int
    {
        return count(array_filter(
            $this->findings,
            static fn (CheckFinding $finding): bool => $finding->level() === $level && ! $finding->accepted,
        ));
    }
}
