<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Generator;

use Closure;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A buffered output that hands every piece of text to a closure the moment
 * it is written, before it keeps it.
 *
 * A command writes its lines one after the other while it works. Through
 * this output a test sees what was on disk when a given line was printed,
 * and can change a file between two plans of one run. No class of the
 * package has to be replaced by a double for that.
 */
final class WatchingOutput extends BufferedOutput
{
    /**
     * @param  Closure(string): void  $watch  called with each piece of text, before it is buffered
     */
    public function __construct(private readonly Closure $watch)
    {
        parent::__construct();
    }

    protected function doWrite(string $message, bool $newline): void
    {
        ($this->watch)($message);

        parent::doWrite($message, $newline);
    }
}
