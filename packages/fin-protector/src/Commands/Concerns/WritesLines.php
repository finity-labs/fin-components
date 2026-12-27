<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Commands\Concerns;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * How the package's commands print a line: in two columns, or plain at the
 * same margin, and the lines a run ends with, set apart from what is above
 * them. Every text is printed as it is given.
 */
trait WritesLines
{
    /**
     * The margin of a plain line: the one a two-column line has.
     */
    private const MARGIN = '  ';

    /**
     * Whether the last thing printed was an empty line.
     */
    private bool $apart = true;

    /**
     * One two-column line, with both columns as they are given: no tag in a
     * class name or in a message of PHP's is read as formatting.
     *
     * @param  array{left: string, right: string}  $line
     * @param  bool  $quiet  shown only to a run that asks for more
     */
    private function say(array $line, bool $quiet = false): void
    {
        if (! $quiet || $this->output->isVerbose()) {
            $this->apart = false;
        }

        $this->components->twoColumnDetail(
            OutputFormatter::escape($line['left']),
            OutputFormatter::escape($line['right']),
            $quiet ? OutputInterface::VERBOSITY_VERBOSE : OutputInterface::VERBOSITY_NORMAL,
        );
    }

    /**
     * The lines a run ends with, apart from the lines about the models.
     *
     * @param  list<string>  $lines
     */
    private function close(array $lines): void
    {
        if (! $this->apart) {
            $this->newLine();
        }

        foreach ($lines as $line) {
            $this->plain($line);
        }

        $this->newLine();
    }

    /**
     * A plain line, word for word, at the margin of the lines above it.
     */
    private function plain(string $text): void
    {
        $this->line(self::MARGIN.OutputFormatter::escape($text));
    }
}
