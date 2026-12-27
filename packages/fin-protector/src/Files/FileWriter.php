<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Files;

use FinityLabs\FinProtector\Generator\HostLayout;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * The one way the package puts a PHP file on the host's disk.
 *
 * A file is written only inside the project and under no vendor folder, by
 * where the path really is. The text has to parse, and a text that replaces
 * a file also has to pass PHP's lint, which finds what a parse lets through.
 * The text goes to a temporary file in the target's folder and is moved into
 * place, so the file is never there half written. A refusal is a reason in
 * words, and nothing is thrown.
 *
 * What stands against a path before the text is looked at can be asked
 * beforehand, with nothing made: a plan then says what the write would say.
 */
final class FileWriter
{
    public function __construct(private readonly HostLayout $layout) {}

    /**
     * Writes the text as it is given, at the place the path really leads to.
     * A file that is there keeps its mode, and a link to it stays a link; a
     * new file gets the mode the umask gives, and its folders are made.
     *
     * @return string|null null when the file is in place, else the reason nothing was written
     */
    public function write(string $path, string $content): ?string
    {
        $temporary = null;

        try {
            $refused = PhpFile::parses($content);

            if ($refused !== null) {
                return 'the result does not parse: '.$refused;
            }

            $refused = $this->place($path);

            if ($refused !== null) {
                return $refused;
            }

            $target = $this->layout->real($path);
            $exists = is_file($target);
            $directory = dirname($target);

            $refused = $this->folder($directory, true);

            if ($refused !== null) {
                return $refused;
            }

            $made = @tempnam($directory, '.fin-protector-');

            if ($made === false) {
                return 'the temporary file could not be written';
            }

            $temporary = $made;

            // tempnam() falls back to the system's temporary folder when it cannot use the one it was given.
            if (dirname($temporary) !== $directory || file_put_contents($temporary, $content) !== strlen($content)) {
                return 'the temporary file could not be written';
            }

            $refused = $exists ? $this->lint($temporary, $target) : null;

            if ($refused !== null) {
                return $refused;
            }

            // tempnam() makes the file 0600.
            $mode = $exists ? fileperms($target) : false;
            chmod($temporary, $mode === false ? 0666 & ~umask() : $mode & 0777);

            if (! @rename($temporary, $target)) {
                return 'the file could not be moved into place';
            }

            $temporary = null;
            clearstatcache(true, $target);

            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($target, true);
            }

            return null;
        } catch (Throwable $error) {
            return 'the file could not be written: '.$error->getMessage();
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * The reason write() would give for the path before it looks at the
     * text, or null: a target under a vendor folder or outside the project,
     * a file that is not writable, a folder that is not writable or could
     * not be created. Nothing is made for the question: where the folder is
     * not there, the nearest folder above it that is there is asked.
     *
     * What only the write can find is not asked: a text that does not
     * parse, the temporary file, PHP's lint, the move.
     */
    public function refusalFor(string $path): ?string
    {
        try {
            return $this->place($path) ?? $this->folder(dirname($this->layout->real($path)), false);
        } catch (Throwable $error) {
            return 'the file could not be written: '.$error->getMessage();
        }
    }

    /**
     * What stands against the place itself, before its folder is looked
     * at: where the path really leads, and a file there that cannot be
     * written to.
     *
     * @return string|null the reason the place cannot take the file
     */
    private function place(string $path): ?string
    {
        if ($this->layout->inVendor($path)) {
            return 'the target is under a vendor folder';
        }

        if (! $this->layout->inProject($path)) {
            return 'the target is outside the project';
        }

        $target = $this->layout->real($path);

        // A move alone would replace a read-only file in a writable folder.
        if (is_file($target) && ! is_writable($target)) {
            return 'the file is not writable';
        }

        return null;
    }

    /**
     * Makes the target's folder where it is not there, with the mode the
     * umask gives, and only below a folder that can be written to. With
     * $make off nothing is made, and the answer is the one the making would
     * end with.
     *
     * @return string|null the reason the folder cannot take the file
     */
    private function folder(string $directory, bool $make): ?string
    {
        if (! is_dir($directory)) {
            $above = dirname($directory);

            while (! file_exists($above) && dirname($above) !== $above) {
                $above = dirname($above);
            }

            if (! is_dir($above)) {
                return 'the folder could not be created';
            }

            if (! is_writable($above)) {
                return 'the folder is not writable';
            }

            if (! $make) {
                // A file, or a link that leads nowhere, where a folder would go is what the making stops at.
                for ($missing = $directory; $missing !== $above; $missing = dirname($missing)) {
                    if (file_exists($missing) || is_link($missing)) {
                        return 'the folder could not be created';
                    }
                }

                return null;
            }

            if (! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
                return 'the folder could not be created';
            }
        }

        return is_writable($directory) ? null : 'the folder is not writable';
    }

    /**
     * PHP's own check of the temporary file. One method written twice and
     * one parameter name written twice both parse, and only this finds them.
     *
     * The three settings make PHP print the same on every host: the error
     * that stops it, on standard output, and no warning or deprecation
     * before it. A host's own settings can hide the error or send it to a
     * log. The file is named from the project root in what is passed on.
     *
     * @return string|null the reason the file must not replace the target
     */
    private function lint(string $temporary, string $target): ?string
    {
        $name = $this->layout->relative($target);
        $settings = ['-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'error_reporting='.(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)];

        try {
            $result = Process::timeout(15)->run([\Illuminate\Support\php_binary(), ...$settings, '-l', $temporary]);
        } catch (Throwable $error) {
            return 'the result could not be linted: '.str_replace($temporary, $name, $error->getMessage());
        }

        if ($result->successful()) {
            return null;
        }

        foreach (preg_split('/\R/', $result->output()."\n".$result->errorOutput()) ?: [] as $line) {
            if (trim($line) !== '') {
                return 'php -l: '.str_replace($temporary, $name, trim($line));
            }
        }

        return 'php -l: exit code '.$result->exitCode();
    }
}
