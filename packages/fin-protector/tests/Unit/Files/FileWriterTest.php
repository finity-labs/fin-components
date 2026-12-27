<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Files\FileWriter;
use FinityLabs\FinProtector\Files\PhpFile;
use FinityLabs\FinProtector\Generator\HostLayout;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\LogicException as ProcessLogicException;

/**
 * The writer's contract. The cases D1 to D6 are the checks the research ran
 * over its prototype of the write path, with the same setup and the same
 * expectation; a title starts with the check's label. The tests after them
 * hold what the package's writer adds: the refusals outside the project and
 * under a vendor folder, and the lint of a file that is replaced.
 *
 * Every test writes into a folder of its own under the system's temporary
 * folder, and the folder is removed after the test. Nothing is written into
 * the package or into the test application's own folders.
 */

/**
 * The folders the running test made, kept for the clean-up.
 *
 * @return ArrayObject<int, string>
 */
function finProtectorWriterMade(): ArrayObject
{
    static $made;

    return $made ??= new ArrayObject;
}

/**
 * A project folder for one test, with an app folder that has a Policies
 * folder, and a vendor folder.
 */
function finProtectorWriterRoot(): string
{
    $root = sys_get_temp_dir().'/fin-protector-host-'.bin2hex(random_bytes(6));

    mkdir($root.'/app/Policies', 0755, true);
    mkdir($root.'/vendor', 0755, true);

    finProtectorWriterMade()->append($root);

    return $root;
}

/**
 * Removes a folder with all it holds. A folder a test made read-only is made
 * writable first, and a link is removed without being followed.
 */
function finProtectorWriterRemove(string $path): void
{
    if (is_link($path) || ! is_dir($path)) {
        @unlink($path);

        return;
    }

    chmod($path, 0755);

    foreach (scandir($path) ?: [] as $name) {
        if ($name !== '.' && $name !== '..') {
            finProtectorWriterRemove($path.'/'.$name);
        }
    }

    rmdir($path);
}

/**
 * The layout of a project folder, with its own vendor folder unless others
 * are given.
 *
 * @param  list<string>|null  $vendorPaths
 */
function finProtectorWriterLayout(string $root, ?array $vendorPaths = null): HostLayout
{
    return new HostLayout(basePath: $root, appPath: $root.'/app', appNamespace: 'App\\', vendorPaths: $vendorPaths ?? [$root.'/vendor']);
}

/**
 * A writer for a project folder.
 *
 * @param  list<string>|null  $vendorPaths
 */
function finProtectorWriterFor(string $root, ?array $vendorPaths = null): FileWriter
{
    return new FileWriter(finProtectorWriterLayout($root, $vendorPaths));
}

/**
 * A policy that parses and compiles, with one method for each name.
 */
function finProtectorWriterPolicy(string ...$methods): string
{
    $body = '';

    foreach ($methods === [] ? ['viewAny'] : $methods as $method) {
        $body .= ($body === '' ? '' : "\n")."    public function {$method}(User \$user): bool\n    {\n        return \$user->can('blog.post.{$method}');\n    }\n";
    }

    return "<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n{$body}}\n";
}

/**
 * The text of check A22: it parses, and PHP does not compile it, because one
 * method is written twice.
 */
function finProtectorWriterTwice(): string
{
    return "<?php\nclass P\n{\n    public function a() {}\n\n    public function a() {}\n}\n";
}

/**
 * Everything below a folder with what it is: a folder, a link with where it
 * leads, or a file with what it holds. Two listings that are the same mean
 * that nothing was made, changed or removed.
 *
 * @return array<string, string>
 */
function finProtectorWriterListing(string $folder, string $prefix = ''): array
{
    $entries = [];

    foreach (scandir($folder) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }

        $path = $folder.'/'.$name;

        if (is_link($path)) {
            $entries[$prefix.$name] = 'link to '.readlink($path);
        } elseif (is_dir($path)) {
            $entries[$prefix.$name] = 'folder';
            $entries += finProtectorWriterListing($path, $prefix.$name.'/');
        } else {
            $entries[$prefix.$name] = 'file: '.file_get_contents($path);
        }
    }

    return $entries;
}

/**
 * The temporary files of the writer that are still below a folder.
 *
 * @return list<string>
 */
function finProtectorWriterLeftovers(string $folder): array
{
    return array_values(array_filter(
        array_keys(finProtectorWriterListing($folder)),
        fn (string $entry): bool => str_starts_with(basename($entry), '.fin-protector-'),
    ));
}

/**
 * Makes a link, or skips the test where the system does not allow one.
 */
function finProtectorWriterLink(string $leadsTo, string $link): void
{
    if (! function_exists('symlink') || ! @symlink($leadsTo, $link)) {
        test()->markTestSkipped('symlink() cannot be used here');
    }
}

afterEach(function (): void {
    foreach (finProtectorWriterMade()->exchangeArray([]) as $root) {
        finProtectorWriterRemove($root);
    }
});

// ---- D. the research's checks of the write path ---------------------------------------------------------------------

it('D1: writes nothing when the result does not parse, and leaves no temporary file', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);
    $broken = "<?php\nclass {";

    expect(PhpFile::parses($broken))->not->toBeNull()
        ->and(finProtectorWriterFor($root)->write($target, $broken))->toBe('the result does not parse: '.PhpFile::parses($broken))
        ->and(finProtectorWriterFor($root)->write($root.'/app/Policies/Blog/CommentPolicy.php', $broken))->toBe('the result does not parse: '.PhpFile::parses($broken))
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('D2: keeps the mode of an existing file of mode 0640, and gives it a new inode', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    chmod($target, 0640);
    $inode = fileinode($target);
    $new = finProtectorWriterPolicy('viewAny', 'update', 'publish');

    expect(finProtectorWriterFor($root)->write($target, $new))->toBeNull()
        ->and(file_get_contents($target))->toBe($new)
        ->and(fileperms($target) & 0777)->toBe(0640)
        ->and(fileinode($target))->not->toBe($inode)
        ->and(finProtectorWriterLeftovers($root))->toBe([]);
});

it('D3: writes a new file in a folder that does not exist yet, with the mode the umask gives and not the 0600 of a temporary file', function (): void {
    $root = finProtectorWriterRoot();
    $fresh = $root.'/app/Policies/Blog/Deep/CommentPolicy.php';
    $text = finProtectorWriterPolicy();

    // A umask of the test's own, so the modes are the same on every machine: 0666 and 0777 less 0007.
    $umask = umask(0007);

    try {
        $reason = finProtectorWriterFor($root)->write($fresh, $text);
    } finally {
        umask($umask);
    }

    expect($reason)->toBeNull()
        ->and(is_file($fresh))->toBeTrue()
        ->and(file_get_contents($fresh))->toBe($text)
        ->and(fileperms($fresh) & 0777)->toBe(0660)
        ->and(fileperms($root.'/app/Policies/Blog') & 0777)->toBe(0770)
        ->and(fileperms($root.'/app/Policies/Blog/Deep') & 0777)->toBe(0770)
        ->and(finProtectorWriterLeftovers($root))->toBe([]);
});

it('D4: refuses a read-only file in a writable folder, which a move alone would have replaced', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, $old = finProtectorWriterPolicy());
    chmod($target, 0440);
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($target, finProtectorWriterPolicy('viewAny', 'update')))->toBe('the file is not writable')
        ->and(file_get_contents($target))->toBe($old)
        ->and(fileperms($target) & 0777)->toBe(0440)
        ->and(finProtectorWriterListing($root))->toBe($before);
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root can write a read-only file, so the check has nothing to refuse.');

it('D5: writes a file reached through a link at its real place, and leaves the link a link', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    $link = $root.'/app/Policies/LinkPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    finProtectorWriterLink($target, $link);
    $new = finProtectorWriterPolicy('viewAny', 'update');

    expect(finProtectorWriterFor($root)->write($link, $new))->toBeNull()
        ->and(is_link($link))->toBeTrue()
        ->and(readlink($link))->toBe($target)
        ->and(is_link($target))->toBeFalse()
        ->and(file_get_contents($target))->toBe($new)
        ->and(finProtectorWriterLeftovers($root))->toBe([]);
});

it('D6: refuses a folder that is not writable, with that reason', function (): void {
    $root = finProtectorWriterRoot();
    $folder = $root.'/app/Policies/Blog/Deep';
    mkdir($folder, 0755, true);
    file_put_contents($folder.'/PostPolicy.php', $old = finProtectorWriterPolicy());
    chmod($folder, 0555);
    $before = finProtectorWriterListing($root);
    $writer = finProtectorWriterFor($root);

    expect($writer->write($folder.'/NewPolicy.php', finProtectorWriterPolicy()))->toBe('the folder is not writable')
        ->and($writer->write($folder.'/PostPolicy.php', finProtectorWriterPolicy('viewAny', 'update')))->toBe('the folder is not writable')
        ->and(file_get_contents($folder.'/PostPolicy.php'))->toBe($old)
        ->and(finProtectorWriterListing($root))->toBe($before);
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root can write into a read-only folder, so the check has nothing to refuse.');

// ---- where a file may be written ------------------------------------------------------------------------------------

it('refuses a new file under the vendor folder, and makes no folder there', function (): void {
    $root = finProtectorWriterRoot();
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($root.'/vendor/acme/audit/src/Policies/EntryPolicy.php', finProtectorWriterPolicy()))->toBe('the target is under a vendor folder')
        ->and(finProtectorWriterListing($root))->toBe($before)
        ->and(file_exists($root.'/vendor/acme'))->toBeFalse();
});

it('refuses to replace a file under the vendor folder', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/vendor/acme/audit/src/Policies/EntryPolicy.php';
    mkdir(dirname($target), 0755, true);
    file_put_contents($target, finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($target, finProtectorWriterPolicy('viewAny', 'update')))->toBe('the target is under a vendor folder')
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('refuses every vendor folder the layout names, and not a folder that only begins like one', function (): void {
    $root = finProtectorWriterRoot();
    $elsewhere = finProtectorWriterRoot();
    $writer = finProtectorWriterFor($root, [$root.'/vendor', $root.'/modules/installed', $elsewhere.'/vendor']);
    $text = finProtectorWriterPolicy();

    expect($writer->write($root.'/modules/installed/acme/audit/src/Policies/EntryPolicy.php', $text))->toBe('the target is under a vendor folder')
        ->and($writer->write($elsewhere.'/vendor/acme/audit/src/Policies/EntryPolicy.php', $text))->toBe('the target is under a vendor folder')
        ->and(file_exists($root.'/modules'))->toBeFalse()
        ->and(finProtectorWriterListing($elsewhere.'/vendor'))->toBe([])
        ->and($writer->write($root.'/vendor-tools/Policies/PostPolicy.php', $text))->toBeNull()
        ->and(file_get_contents($root.'/vendor-tools/Policies/PostPolicy.php'))->toBe($text);
});

it('refuses a path that reaches a vendor folder through a link', function (): void {
    $root = finProtectorWriterRoot();
    mkdir($root.'/vendor/acme/audit/src', 0755, true);
    finProtectorWriterLink($root.'/vendor/acme/audit/src', $root.'/app/Audit');
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($root.'/app/Audit/Policies/EntryPolicy.php', finProtectorWriterPolicy()))->toBe('the target is under a vendor folder')
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('refuses a path written through the vendor folder, also where a link leads from there to a folder of the project', function (): void {
    $root = finProtectorWriterRoot();
    mkdir($root.'/packages/billing/src/Policies', 0755, true);
    mkdir($root.'/vendor/acme', 0755, true);
    file_put_contents($root.'/packages/billing/src/Policies/InvoicePolicy.php', finProtectorWriterPolicy());
    finProtectorWriterLink($root.'/packages/billing', $root.'/vendor/acme/billing');
    $before = finProtectorWriterListing($root);
    $writer = finProtectorWriterFor($root);

    expect($writer->write($root.'/vendor/acme/billing/src/Policies/InvoicePolicy.php', finProtectorWriterPolicy('viewAny', 'update')))->toBe('the target is under a vendor folder')
        ->and($writer->write($root.'/vendor/acme/billing/src/Policies/PaymentPolicy.php', finProtectorWriterPolicy()))->toBe('the target is under a vendor folder')
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('refuses a target outside the project, and writes nothing at either end', function (string $way): void {
    $root = finProtectorWriterRoot();
    $outside = finProtectorWriterRoot();
    file_put_contents($outside.'/app/Policies/PostPolicy.php', finProtectorWriterPolicy());

    if ($way === 'a folder of the project that is a link to a folder outside') {
        finProtectorWriterLink($outside.'/app', $root.'/app/Linked');
    }

    if ($way === 'a file of the project that is a link to a file outside') {
        finProtectorWriterLink($outside.'/app/Policies/PostPolicy.php', $root.'/app/Policies/PostPolicy.php');
    }

    $target = match ($way) {
        'a path outside the project' => $outside.'/app/Policies/CommentPolicy.php',
        'a file outside the project that is there already' => $outside.'/app/Policies/PostPolicy.php',
        'a folder of the project that is a link to a folder outside' => $root.'/app/Linked/Policies/CommentPolicy.php',
        'a file of the project that is a link to a file outside' => $root.'/app/Policies/PostPolicy.php',
        'a path that leaves the project through two dots' => $root.'/app/Policies/../../../'.basename($outside).'/app/Policies/CommentPolicy.php',
        'a path that leaves the project through a folder that is not there' => $root.'/app/New/../../../'.basename($outside).'/app/Policies/CommentPolicy.php',
        default => throw new LogicException('no such way: '.$way),
    };

    $before = [finProtectorWriterListing($root), finProtectorWriterListing($outside)];

    expect(finProtectorWriterFor($root)->write($target, finProtectorWriterPolicy('viewAny', 'update')))->toBe('the target is outside the project')
        ->and([finProtectorWriterListing($root), finProtectorWriterListing($outside)])->toBe($before);
})->with([
    'a path outside the project',
    'a file outside the project that is there already',
    'a folder of the project that is a link to a folder outside',
    'a file of the project that is a link to a file outside',
    'a path that leaves the project through two dots',
    'a path that leaves the project through a folder that is not there',
]);

it('writes a path with two dots at the place the dots lead to, when that is inside the project', function (): void {
    $root = finProtectorWriterRoot();
    $text = finProtectorWriterPolicy();

    expect(finProtectorWriterFor($root)->write($root.'/app/New/../Policies/Blog/CommentPolicy.php', $text))->toBeNull()
        ->and(file_get_contents($root.'/app/Policies/Blog/CommentPolicy.php'))->toBe($text)
        ->and(file_exists($root.'/app/New'))->toBeFalse();
});

// ---- the folder and the file ----------------------------------------------------------------------------------------

it('makes no folder below a folder that is not writable', function (): void {
    $root = finProtectorWriterRoot();
    chmod($root.'/app/Policies', 0555);
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($root.'/app/Policies/Blog/Deep/CommentPolicy.php', finProtectorWriterPolicy()))->toBe('the folder is not writable')
        ->and(finProtectorWriterListing($root))->toBe($before);
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root can write into a read-only folder, so the check has nothing to refuse.');

it('gives a reason and throws nothing where the folder cannot be created because a file is in its way', function (string $below): void {
    $root = finProtectorWriterRoot();
    file_put_contents($root.'/app/Policies/PostPolicy.php', finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($root.'/app/Policies/PostPolicy.php/'.$below, finProtectorWriterPolicy()))->toBe('the folder could not be created')
        ->and(finProtectorWriterListing($root))->toBe($before);
})->with([
    'the file is the folder asked for' => ['CommentPolicy.php'],
    'the file is a folder above the one asked for' => ['Blog/Deep/CommentPolicy.php'],
]);

it('gives a reason and throws nothing for a path PHP itself refuses', function (): void {
    $root = finProtectorWriterRoot();
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($root."/app/Poli\0cies/PostPolicy.php", finProtectorWriterPolicy()))->toStartWith('the file could not be written: ')
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('gives a reason where the target is a folder, and leaves no temporary file', function (): void {
    $root = finProtectorWriterRoot();
    mkdir($root.'/app/Policies/PostPolicy.php');
    $before = finProtectorWriterListing($root);

    expect(finProtectorWriterFor($root)->write($root.'/app/Policies/PostPolicy.php', finProtectorWriterPolicy()))->toBe('the file could not be moved into place')
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('writes what it is given byte for byte, and what the caller reads right after is the new file', function (string $new): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, $old = finProtectorWriterPolicy());
    chmod($target, 0600);
    $fresh = $root.'/app/Policies/CommentPolicy.php';
    $writer = finProtectorWriterFor($root);

    // The caller has asked about the file before, so PHP remembers its size and its mode.
    expect(filesize($target))->toBe(strlen($old))
        ->and(fileperms($target) & 0777)->toBe(0600)
        ->and(file_exists($fresh))->toBeFalse();

    expect($writer->write($target, $new))->toBeNull()
        ->and(file_get_contents($target))->toBe($new)
        ->and(filesize($target))->toBe(strlen($new))
        ->and(fileperms($target) & 0777)->toBe(0600)
        ->and($writer->write($fresh, $new))->toBeNull()
        ->and(file_exists($fresh))->toBeTrue()
        ->and(file_get_contents($fresh))->toBe($new)
        ->and(finProtectorWriterLeftovers($root))->toBe([]);
})->with([
    'LF and a final newline' => [finProtectorWriterPolicy('viewAny', 'update')],
    'CRLF line ends' => [str_replace("\n", "\r\n", finProtectorWriterPolicy('viewAny', 'update'))],
    'no final newline' => [rtrim(finProtectorWriterPolicy('viewAny', 'update'))],
    'tabs' => [str_replace('    ', "\t", finProtectorWriterPolicy('viewAny', 'update'))],
]);

// ---- the lint -------------------------------------------------------------------------------------------------------

it('does not replace a file by a text that parses and does not compile, and says what PHP says of it', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);

    $reason = finProtectorWriterFor($root)->write($target, finProtectorWriterTwice());

    expect(PhpFile::parses(finProtectorWriterTwice()))->toBeNull()
        ->and($reason)->toStartWith('php -l: ')
        ->and($reason)->toContain('Cannot redeclare')
        ->and($reason)->toContain(' in app/Policies/PostPolicy.php on line 6')
        ->and($reason)->not->toContain('.fin-protector-')
        ->and($reason)->not->toContain("\n")
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('takes a lint that ended with 0 as passed, whatever it printed', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    $new = finProtectorWriterPolicy('viewAny', 'update');

    Process::fake(fn (PendingProcess $process) => Process::result(
        output: "\nDeprecated: Using \${var} in strings is deprecated, use {\$var} instead in ".end($process->command)." on line 9\nNo syntax errors detected in ".end($process->command)."\n",
        errorOutput: "PHP Warning:  Module \"intl\" is already loaded in Unknown on line 0\n",
    ));

    expect(finProtectorWriterFor($root)->write($target, $new))->toBeNull()
        ->and(file_get_contents($target))->toBe($new)
        ->and(finProtectorWriterLeftovers($root))->toBe([]);
});

it('lints the temporary file in the target\'s folder with the PHP that runs the command, once', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    $new = finProtectorWriterPolicy('viewAny', 'update');
    $ran = [];

    Process::fake(function (PendingProcess $process) use (&$ran) {
        $ran[] = [$process->command, file_get_contents(end($process->command)), $process->timeout];

        return Process::result();
    });

    expect(finProtectorWriterFor($root)->write($target, $new))->toBeNull()
        ->and($ran)->toHaveCount(1)
        ->and(array_slice($ran[0][0], 0, -1))->toBe([\Illuminate\Support\php_binary(), '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'error_reporting='.(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR), '-l'])
        ->and(dirname(end($ran[0][0])))->toBe($root.'/app/Policies')
        ->and(basename(end($ran[0][0])))->toStartWith('.fin-protector-')
        ->and($ran[0][1])->toBe($new)
        ->and($ran[0][2])->toBe(15)
        ->and(file_get_contents($target))->toBe($new)
        ->and(finProtectorWriterLeftovers($root))->toBe([]);
});

it('words a failed lint as the first line PHP printed, with the file named from the project root', function (string $output, string $errorOutput, string $reason): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);

    Process::fake(fn (PendingProcess $process) => Process::result(
        output: str_replace('{file}', end($process->command), $output),
        errorOutput: str_replace('{file}', end($process->command), $errorOutput),
        exitCode: 255,
    ));

    expect(finProtectorWriterFor($root)->write($target, finProtectorWriterPolicy('viewAny', 'update')))->toBe($reason)
        ->and(finProtectorWriterListing($root))->toBe($before);
})->with([
    'the message on standard output, after an empty line' => ["\nFatal error: Cannot redeclare P::a() in {file} on line 6\n\nErrors parsing {file}\n", '', 'php -l: Fatal error: Cannot redeclare P::a() in app/Policies/PostPolicy.php on line 6'],
    'the message with CRLF line ends' => ["\r\nFatal error: Cannot redeclare P::a() in {file} on line 6\r\nErrors parsing {file}\r\n", '', 'php -l: Fatal error: Cannot redeclare P::a() in app/Policies/PostPolicy.php on line 6'],
    'standard output before standard error' => ["Errors parsing {file}\n", "PHP Fatal error:  Cannot redeclare P::a() in {file} on line 6\n", 'php -l: Errors parsing app/Policies/PostPolicy.php'],
    'only standard error' => ['', "sh: 1: exec: php: not found\n", 'php -l: sh: 1: exec: php: not found'],
    'nothing printed' => ['', '', 'php -l: exit code 255'],
]);

it('does not replace a file where the lint cannot be run, and says so', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    file_put_contents($target, finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);

    Process::fake(function (): never {
        throw new ProcessLogicException('The Process class relies on proc_open, which is not available on your PHP installation.');
    });

    expect(finProtectorWriterFor($root)->write($target, finProtectorWriterPolicy('viewAny', 'update')))->toBe('the result could not be linted: The Process class relies on proc_open, which is not available on your PHP installation.')
        ->and(finProtectorWriterListing($root))->toBe($before);
});

it('writes a new file without a lint run', function (): void {
    $root = finProtectorWriterRoot();
    $fresh = $root.'/app/Policies/Blog/CommentPolicy.php';
    $text = finProtectorWriterPolicy();

    Process::fake();

    expect(finProtectorWriterFor($root)->write($fresh, $text))->toBeNull()
        ->and(file_get_contents($fresh))->toBe($text);

    Process::assertNothingRan();
});

it('writes a new file also where the lint could not be run', function (): void {
    $root = finProtectorWriterRoot();
    $fresh = $root.'/app/Policies/CommentPolicy.php';

    Process::fake(function (): never {
        throw new ProcessLogicException('The Process class relies on proc_open, which is not available on your PHP installation.');
    });

    expect(finProtectorWriterFor($root)->write($fresh, finProtectorWriterPolicy()))->toBeNull()
        ->and(is_file($fresh))->toBeTrue();
});

// ---- asked beforehand -----------------------------------------------------------------------------------------------

it('says beforehand why it would refuse a path, in the words write() uses, and creates nothing', function (string $case, string $sentence): void {
    if (in_array($case, ['a file that is read-only', 'a file in a read-only folder', 'a folder that is not there, below a read-only folder'], true) && function_exists('posix_geteuid') && posix_geteuid() === 0) {
        test()->markTestSkipped('root can write a read-only file and into a read-only folder, so the check has nothing to refuse.');
    }

    $root = finProtectorWriterRoot();
    $outside = finProtectorWriterRoot();
    file_put_contents($root.'/app/Policies/PostPolicy.php', finProtectorWriterPolicy());

    $path = match ($case) {
        'a path under a vendor folder' => $root.'/vendor/acme/audit/src/Policies/EntryPolicy.php',
        'a path outside the project' => $outside.'/app/Policies/CommentPolicy.php',
        'a file that is read-only' => $root.'/app/Policies/PostPolicy.php',
        'a file in a read-only folder' => $root.'/app/Policies/PostPolicy.php',
        'a folder that is not there, below a read-only folder' => $root.'/app/Policies/Blog/Deep/CommentPolicy.php',
        'a folder that is a file' => $root.'/app/Policies/PostPolicy.php/CommentPolicy.php',
        'a folder that is not there, below a file' => $root.'/app/Policies/PostPolicy.php/Blog/Deep/CommentPolicy.php',
        default => throw new LogicException('no such case: '.$case),
    };

    if ($case === 'a file that is read-only') {
        chmod($root.'/app/Policies/PostPolicy.php', 0440);
    }

    if (in_array($case, ['a file in a read-only folder', 'a folder that is not there, below a read-only folder'], true)) {
        chmod($root.'/app/Policies', 0555);
    }

    $before = [finProtectorWriterListing($root), finProtectorWriterListing($outside)];
    $writer = finProtectorWriterFor($root);

    $asked = $writer->refusalFor($path);

    // The question made no folder and no temporary file, at either end.
    expect([finProtectorWriterListing($root), finProtectorWriterListing($outside)])->toBe($before)
        ->and($asked)->toBe($sentence)
        // The write then says the same of that path, and it too leaves everything as it was.
        ->and($writer->write($path, finProtectorWriterPolicy('viewAny', 'update')))->toBe($asked)
        ->and([finProtectorWriterListing($root), finProtectorWriterListing($outside)])->toBe($before);
})->with([
    'a path under a vendor folder' => ['a path under a vendor folder', 'the target is under a vendor folder'],
    'a path outside the project' => ['a path outside the project', 'the target is outside the project'],
    'a file that is read-only' => ['a file that is read-only', 'the file is not writable'],
    'a file in a read-only folder' => ['a file in a read-only folder', 'the folder is not writable'],
    'a path whose folder is not there below a read-only folder' => ['a folder that is not there, below a read-only folder', 'the folder is not writable'],
    'a path whose folder is a file' => ['a folder that is a file', 'the folder could not be created'],
    'a path whose folder is not there below a file' => ['a folder that is not there, below a file', 'the folder could not be created'],
]);

it('gives no reason beforehand for a file that can be replaced and for a new file in a folder that is not there yet, and makes neither', function (): void {
    $root = finProtectorWriterRoot();
    $target = $root.'/app/Policies/PostPolicy.php';
    $fresh = $root.'/app/Policies/Blog/Deep/CommentPolicy.php';
    file_put_contents($target, $old = finProtectorWriterPolicy());
    $before = finProtectorWriterListing($root);
    $writer = finProtectorWriterFor($root);

    expect($writer->refusalFor($target))->toBeNull()
        ->and($writer->refusalFor($fresh))->toBeNull()
        ->and($writer->refusalFor($root.'/app/Policies/CommentPolicy.php'))->toBeNull()
        // The folder that is not there yet is still not there, and nothing else moved.
        ->and(file_exists($root.'/app/Policies/Blog'))->toBeFalse()
        ->and(file_get_contents($target))->toBe($old)
        ->and(finProtectorWriterListing($root))->toBe($before)
        // What it passed, the writer then writes.
        ->and($writer->write($fresh, finProtectorWriterPolicy()))->toBeNull()
        ->and($writer->write($target, finProtectorWriterPolicy('viewAny', 'update')))->toBeNull();
});

it('gives a reason beforehand and throws nothing for a path PHP itself refuses', function (): void {
    $root = finProtectorWriterRoot();
    $before = finProtectorWriterListing($root);
    $writer = finProtectorWriterFor($root);
    $path = $root."/app/Poli\0cies/PostPolicy.php";

    expect($writer->refusalFor($path))->toStartWith('the file could not be written: ')
        ->and($writer->refusalFor($path))->toBe($writer->write($path, finProtectorWriterPolicy()))
        ->and(finProtectorWriterListing($root))->toBe($before);
});
