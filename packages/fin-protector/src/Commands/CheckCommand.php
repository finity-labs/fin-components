<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Commands;

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckLines;
use FinityLabs\FinProtector\Commands\Concerns\WritesLines;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Says what is missing or wrong in the app's permissions: one line per
 * finding with what settles it, the worst first, then a count. It changes
 * nothing and asks nothing at the terminal, so it runs the same in a
 * terminal, in a pipeline and in production, and no switch turns it off.
 * It only reads, but for one thing: where a user model does not ask for a
 * panel's permission yet, it calls that model's own canAccessPanel() for
 * every user, in transactions it rolls back. What that method does beyond
 * the model's own connection is not taken back.
 *
 * It ends with 1 where it found an error that is not accepted in the config,
 * and else with 0. With --strict a warning that is not accepted, or row
 * checks that could not run, end it with 1 too. Every sentence it prints
 * comes from CheckLines and the findings, in English.
 *
 * With --json it prints the same result as one object on one line and
 * nothing else, every finding in it whatever -v says, and ends with the same
 * code. With -q beside it, it prints nothing, as any run with -q does.
 */
class CheckCommand extends Command
{
    use WritesLines;

    protected $signature = 'fin-protector:check
        {--strict : Fail on a warning too, and where the permission rows could not be read}
        {--json : Print the result as one JSON object, with every finding in it}';

    protected $description = 'Report what is missing or wrong in the policies, the declared permissions and the permission rows, with what settles it';

    public function handle(Checker $checker, CheckLines $lines): int
    {
        $result = $checker->result();

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode($result->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), OutputInterface::OUTPUT_RAW);

            return $result->exitCode((bool) $this->option('strict'));
        }

        $this->newLine();

        $this->apart = true;

        foreach ($lines->lines($result, $this->output->isVerbose()) as $line) {
            if (is_string($line)) {
                $this->plain($line);

                $this->apart = false;

                continue;
            }

            $this->say($line);
        }

        $this->close([$lines->closing($result)]);

        return $result->exitCode((bool) $this->option('strict'));
    }
}
