<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Files\PhpFile;

/**
 * The editor's contract. The cases A1 to A23, B1 to B10 and C1 to C11 are the
 * checks the research ran over its prototype, with the same input and the
 * same expectation; a title starts with the check's label. The tests after
 * them hold what the package's editor does beyond the prototype.
 *
 * Nothing here touches the disk but the lint, which needs a file to hand to
 * PHP.
 */

/**
 * One method as a caller hands it to the editor: "\n" line ends and four
 * blanks a level, from column 0.
 */
function finProtectorPolicyMethod(string $ability, string $user = 'User', ?string $model = 'Post', string $key = 'blog.post', bool $optional = false): string
{
    $short = $model === null ? '' : substr('\\'.$model, (int) strrpos('\\'.$model, '\\') + 1);
    $record = $model === null ? '' : ', '.($optional ? '?' : '').$model.' $'.lcfirst($short).($optional ? ' = null' : '');

    return "public function {$ability}({$user} \$user{$record}): bool\n{\n    return \$user->can('{$key}.{$ability}');\n}";
}

/**
 * The three methods most cases ask for.
 *
 * @return array<string, string>
 */
function finProtectorWantedMethods(): array
{
    return [
        'viewAny' => finProtectorPolicyMethod('viewAny', model: null),
        'update' => finProtectorPolicyMethod('update'),
        'publish' => finProtectorPolicyMethod('publish', optional: true),
    ];
}

/**
 * One run of "add what is missing": the methods the class does not write in
 * this file are added. The result or the reason nothing was read, and the
 * names that were added.
 *
 * @param  array<string, string>  $wanted
 *
 * @return array{0: string, 1: list<string>}
 */
function finProtectorAddMissing(string $code, string $class, array $wanted): array
{
    $file = PhpFile::read($code);

    if (is_string($file)) {
        return [$file, []];
    }

    $map = $file->find($class);

    if (is_string($map)) {
        return [$map, []];
    }

    $missing = array_values(array_filter(array_keys($wanted), fn (string $name): bool => ! isset($map['methods'][strtolower($name)])));
    $file->addMethods($map, array_map(fn (string $name): string => $wanted[$name], $missing));

    return [$file->result(), $missing];
}

/**
 * One forced run: every wanted method the class writes in this file is
 * replaced. The result, and each replaced method as it stood.
 *
 * @param  array<string, string>  $wanted
 *
 * @return array{0: string, 1: array<string, string|null>}
 */
function finProtectorForce(string $code, string $class, array $wanted): array
{
    $file = PhpFile::read($code);
    $map = $file->find($class);
    $old = [];

    foreach ($wanted as $name => $method) {
        if (isset($map['methods'][strtolower($name)])) {
            $old[$name] = $file->replaceMethod($map, $name, $method);
        }
    }

    return [$file->result(), $old];
}

/**
 * Which line end a text has: "lf", "crlf" or "mixed".
 */
function finProtectorLineEnd(string $code): string
{
    $crlf = substr_count($code, "\r\n");
    $lf = substr_count($code, "\n") - $crlf;

    return match (true) {
        $crlf > 0 && $lf > 0 => 'mixed',
        $crlf > 0 => 'crlf',
        default => 'lf',
    };
}

/**
 * A plain policy: LF, four blanks, a final newline, one method.
 */
function finProtectorPlainPolicy(): string
{
    return "<?php\n\nnamespace App\\Policies\\Blog;\n\nuse App\\Models\\Blog\\Post;\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n    public function viewAny(User \$user): bool\n    {\n        return \$user->can('blog.post.viewAny');\n    }\n}\n";
}

/**
 * A policy with an empty body.
 */
function finProtectorEmptyPolicy(): string
{
    return "<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\Post;\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n}\n";
}

/**
 * A file made to mislead a reader that counts braces or looks for words: two
 * bracketed namespaces with one class name, an anonymous class, heredocs,
 * and both ways of writing a variable inside a string.
 */
function finProtectorHardFile(): string
{
    return <<<'PHP_'
    <?php

    namespace App\Other {
        class PostPolicy
        {
            public function update($user): bool { return false; }
        }
    }

    namespace App\Policies\Blog {
        use App\Models\Blog\Post;
        use App\Models\User as Account;

        #[\Attr(['a' => '{'])]
        final class PostPolicy
        {
            private const MARK = '}{';

            public function viewAny(Account $user): bool
            {
                $helper = new class {
                    public function update(): string
                    {
                        return "nested {$this->name()} and ${legacy}";
                    }

                    public function name(): string { return 'x'; }
                };

                $text = <<<TXT
                function publish() { not code } }
                TXT;

                $raw = <<<'RAW'
                { { {
                RAW;

                return match (true) {
                    default => (fn (): bool => $user->can('blog.post.viewAny'))(),
                };
            }
        }

        class SecondClass
        {
            public function publish(): void {}
        }
    }
    PHP_;
}

/**
 * A policy somebody has worked on by hand: a trait with a block, a comment,
 * a docblock and two attributes above a method, a name in capitals, a method
 * on one line with a comment after it, an attribute on a method's own line,
 * and a second class in the file.
 */
function finProtectorHandEditedPolicy(): string
{
    return <<<'PHP_'
    <?php

    namespace App\Policies\Blog;

    use App\Models\Blog\Post;
    use App\Models\User as Account;

    final class PostPolicy
    {
        use SomeTrait {
            SomeTrait::foo as protected bar;
        }

        private const MARK = '}{';

        public function viewAny(Account $user): bool
        {
            return $user->can('blog.post.viewAny');
        }

        // Editors may only touch their own posts.
        /**
         * A docblock with } and { and the word function in it.
         */
        #[SomeAttribute(['a' => [1, 2]], name: 'x')]
        #[Another]
        final public function UPDATE(Account $user, Post $post): bool
        {
            $owners = collect([$post->author_id])->filter(function ($id) use ($user) {
                return $id === $user->id;
            });

            $helper = new class {
                public function update(): string
                {
                    return "nested {$this->name()} and ${legacy}";
                }

                public function name(): string { return 'x'; }
            };

            $text = <<<TXT
            function publish() { not code }
            TXT;

            return match (true) {
                $owners->isNotEmpty() => $user->can('blog.post.update'),
                default => false,
            };
        }

        public function delete(Account $user, Post $post): bool { return false; } // one line, with a comment after it

        #[Deprecated] public function restore(Account $user, Post $post): bool
        {
            return true;
        }
    }

    class SecondClassInTheSameFile
    {
        public function update(): void {}
    }
    PHP_;
}

/**
 * What a forced run asks of the hand-edited policy.
 *
 * @return array<string, string>
 */
function finProtectorForcedMethods(): array
{
    return [
        'update' => finProtectorPolicyMethod('update', 'Account'),
        'delete' => finProtectorPolicyMethod('delete', 'Account'),
        'restore' => finProtectorPolicyMethod('restore', 'Account'),
        'publish' => finProtectorPolicyMethod('publish', 'Account'),
    ];
}

/**
 * A policy with a namespace line, no import, and a trait in its body.
 */
function finProtectorPolicyWithNoImports(): string
{
    return "<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n    use HandlesAuthorization;\n}\n";
}

// ---- A. adding methods ----------------------------------------------------------------------------------------------

it('A1: adds update and publish before the closing brace of a file with LF and four blanks, and keeps every earlier byte', function (): void {
    $plain = finProtectorPlainPolicy();

    [$out, $added] = finProtectorAddMissing($plain, 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    expect($added)->toBe(['update', 'publish'])
        ->and(finProtectorLint($out))->toBe('ok')
        ->and($out)->toStartWith(substr($plain, 0, (int) strrpos($plain, "    }\n") + 6))
        ->and($out)->toEndWith("    }\n}\n")
        ->and($out)->toBe("<?php\n\nnamespace App\\Policies\\Blog;\n\nuse App\\Models\\Blog\\Post;\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n    public function viewAny(User \$user): bool\n    {\n        return \$user->can('blog.post.viewAny');\n    }\n\n    public function update(User \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.update');\n    }\n\n    public function publish(User \$user, ?Post \$post = null): bool\n    {\n        return \$user->can('blog.post.publish');\n    }\n}\n");
});

it('A2: finds nothing to add on a second run, and hands the text back byte for byte', function (): void {
    [$out] = finProtectorAddMissing(finProtectorPlainPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    [$again, $addedAgain] = finProtectorAddMissing($out, 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    expect($again)->toBe($out)
        ->and($addedAgain)->toBe([]);
});

it('A3: ends the added lines of a CRLF file in CRLF, and gives the LF result once the line ends are folded', function (): void {
    $plain = finProtectorPlainPolicy();

    [$out] = finProtectorAddMissing(str_replace("\n", "\r\n", $plain), 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    expect(finProtectorLineEnd($out))->toBe('crlf')
        ->and(finProtectorLint($out))->toBe('ok')
        ->and(str_replace("\r\n", "\n", $out))->toBe(finProtectorAddMissing($plain, 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods())[0]);
});

it('A4: leaves a CRLF file as it is on a second run', function (): void {
    [$out] = finProtectorAddMissing(str_replace("\n", "\r\n", finProtectorPlainPolicy()), 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    [$again, $addedAgain] = finProtectorAddMissing($out, 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    expect($again)->toBe($out)
        ->and($addedAgain)->toBe([]);
});

it('A5: indents the added methods with tabs in a file that uses tabs, with no run of four blanks anywhere', function (): void {
    [$out] = finProtectorAddMissing(str_replace('    ', "\t", finProtectorPlainPolicy()), 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    expect($out)->not->toContain('    ')
        ->and($out)->toContain("\n\tpublic function update(User \$user, Post \$post): bool\n\t{\n\t\treturn \$user->can('blog.post.update');\n\t}\n")
        ->and(finProtectorLint($out))->toBe('ok');
});

it('A6: adds no final newline to a file that has none', function (): void {
    [$out] = finProtectorAddMissing(rtrim(finProtectorPlainPolicy(), "\n"), 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods());

    expect($out)->toEndWith("    }\n}")
        ->and(finProtectorLint($out))->toBe('ok');
});

it('A7: makes the method the first line of an empty body, with no blank line before it', function (): void {
    [$out] = finProtectorAddMissing(finProtectorEmptyPolicy(), 'App\\Policies\\PostPolicy', ['viewAny' => finProtectorWantedMethods()['viewAny']]);

    expect($out)->toBe("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\Post;\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n    public function viewAny(User \$user): bool\n    {\n        return \$user->can('blog.post.viewAny');\n    }\n}\n");
});

it('A8: opens the body of a class written with both braces on its own line', function (): void {
    [$out] = finProtectorAddMissing("<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy {}\n", 'App\\Policies\\PostPolicy', ['viewAny' => finProtectorWantedMethods()['viewAny']]);

    expect(finProtectorLint($out))->toBe('ok')
        ->and($out)->toContain("class PostPolicy {\n    public function viewAny(User \$user): bool\n    {\n")
        ->and($out)->toEndWith("    }\n}\n");
});

it('A9: puts the method after a comment that ends a body with a trait and a constant, and keeps the comment', function (): void {
    $traitOnly = "<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n    use HandlesAuthorization;\n\n    private const OWNER = 'owner';\n\n    // nothing else yet\n}\n";

    [$out] = finProtectorAddMissing($traitOnly, 'App\\Policies\\PostPolicy', ['viewAny' => finProtectorWantedMethods()['viewAny']]);

    expect(finProtectorLint($out))->toBe('ok')
        ->and($out)->toContain("    // nothing else yet\n\n    public function viewAny(User \$user): bool\n");
});

it('A10: finds the class of the asked namespace among two of one name, and reads only its own methods', function (): void {
    $file = PhpFile::read(finProtectorHardFile());

    expect($file)->toBeInstanceOf(PhpFile::class);

    $class = $file->find('App\\Policies\\Blog\\PostPolicy');

    expect($class)->toBeArray()
        ->and(array_keys($class['methods']))->toBe(['viewany']);
});

it('A11: adds a method to that class at its own indentation of eight and twelve blanks', function (): void {
    [$out, $added] = finProtectorAddMissing(finProtectorHardFile(), 'App\\Policies\\Blog\\PostPolicy', ['viewAny' => 'x', 'update' => finProtectorPolicyMethod('update', 'Account')]);

    expect($added)->toBe(['update'])
        ->and(finProtectorLint($out))->toBe('ok')
        ->and(substr_count($out, 'blog.post.update'))->toBe(1)
        ->and(strpos($out, 'blog.post.update'))->toBeGreaterThan(strpos($out, 'namespace App\\Policies\\Blog'))
        ->and(strpos($out, 'blog.post.update'))->toBeLessThan(strpos($out, 'class SecondClass'))
        ->and($out)->toContain("        public function update(Account \$user, Post \$post): bool\n        {\n            return \$user->can('blog.post.update');\n        }\n    }\n\n    class SecondClass");
});

it('refuses in words what it cannot edit, and adds nothing', function (string $code, string $reason): void {
    [$out, $added] = finProtectorAddMissing($code, 'App\\Policies\\PostPolicy', finProtectorWantedMethods());

    expect($added)->toBe([])
        ->and($out)->toContain($reason);
})->with([
    'A12: an interface of that name' => ["<?php\nnamespace App\\Policies;\ninterface PostPolicy\n{\n}\n", 'App\\Policies\\PostPolicy is an interface, not a class'],
    'A13: a trait of that name' => ["<?php\nnamespace App\\Policies;\ntrait PostPolicy\n{\n}\n", 'App\\Policies\\PostPolicy is a trait, not a class'],
    'A14: an enum of that name' => ["<?php\nnamespace App\\Policies;\nenum PostPolicy\n{\n    case A;\n}\n", 'App\\Policies\\PostPolicy is an enum, not a class'],
    'A15: a missing brace' => ["<?php\nnamespace App\\Policies;\nclass PostPolicy\n{\n    public function viewAny(\$u): bool\n    {\n        return true;\n\n}\n", 'does not parse: '],
    'A16: a syntax error inside a method' => ["<?php\nnamespace App\\Policies;\nclass PostPolicy\n{\n    public function viewAny(\$u): bool { return true }\n}\n", 'does not parse: '],
    'A17: the class is not in the file' => ["<?php\nnamespace App\\Policies;\nclass OtherPolicy\n{\n}\n", 'no class App\\Policies\\PostPolicy in the file'],
    'A18: only an anonymous class' => ["<?php\nnamespace App\\Policies;\nreturn new class {\n    public function update() {}\n};\n", 'no class App\\Policies\\PostPolicy in the file'],
]);

it('A19: keeps a closing tag and the text after it', function (): void {
    $closingTag = "<?php\nnamespace App\\Policies;\nclass PostPolicy\n{\n}\n?>\ntrailing text\n";

    [$out] = finProtectorAddMissing($closingTag, 'App\\Policies\\PostPolicy', ['viewAny' => finProtectorWantedMethods()['viewAny']]);

    expect(finProtectorLint($out))->toBe('ok')
        ->and($out)->toEndWith("}\n?>\ntrailing text\n");
});

it('A20: sees a file with both line ends as mixed, and takes the more frequent one', function (): void {
    $file = PhpFile::read("<?php\r\n\r\nnamespace App\\Policies;\r\n\r\nclass PostPolicy\r\n{\n    public function viewAny(\$u): bool\n    {\n        return true;\n    }\n}\n");

    expect($file)->toBeInstanceOf(PhpFile::class)
        ->and($file->mixedEol)->toBeTrue()
        ->and($file->eol)->toBe("\n");

    $crlf = PhpFile::read(str_replace("\n", "\r\n", finProtectorPlainPolicy()));
    $lf = PhpFile::read(finProtectorPlainPolicy());

    expect($crlf->mixedEol)->toBeFalse()
        ->and($crlf->eol)->toBe("\r\n")
        ->and($lf->mixedEol)->toBeFalse()
        ->and($lf->eol)->toBe("\n");
});

it('A21: reads methods named list and print as methods', function (): void {
    $file = PhpFile::read("<?php\nnamespace App\\Policies;\nclass PostPolicy\n{\n    public function list(\$u): bool { return true; }\n\n    public function print(\$u): bool { return true; }\n}\n");

    expect(array_keys($file->find('App\\Policies\\PostPolicy')['methods']))->toBe(['list', 'print']);
});

it('A22: says of a class with one method twice that it parses, though PHP does not compile it', function (): void {
    $duplicate = "<?php\nclass P\n{\n    public function a() {}\n\n    public function a() {}\n}\n";

    expect(PhpFile::parses($duplicate))->toBeNull()
        ->and(PhpFile::read($duplicate))->toBeInstanceOf(PhpFile::class)
        ->and(finProtectorLint($duplicate))->not->toBe('ok');
});

it('A23: says of a method with one parameter name twice that it parses, though PHP does not compile it', function (): void {
    $twoUsers = "<?php\nclass UserPolicy\n{\n    public function update(User \$user, User \$user): bool { return true; }\n}\n";

    expect(PhpFile::parses($twoUsers))->toBeNull()
        ->and(PhpFile::read($twoUsers))->toBeInstanceOf(PhpFile::class)
        ->and(finProtectorLint($twoUsers))->not->toBe('ok');
});

// ---- B. replacing a method ------------------------------------------------------------------------------------------

it('B1: replaces update, delete and restore, and leaves publish, which the file does not write, to the add step', function (): void {
    [, $old] = finProtectorForce(finProtectorHandEditedPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect(array_keys($old))->toBe(['update', 'delete', 'restore']);
});

it('B2: gives a forced result that lints', function (): void {
    [$out] = finProtectorForce(finProtectorHandEditedPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect(finProtectorLint($out))->toBe('ok');
});

it('B3: keeps the comment, the docblock and both attributes above a replaced method, and drops its final and its capitals', function (): void {
    [$out] = finProtectorForce(finProtectorHandEditedPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect($out)->toContain("    // Editors may only touch their own posts.\n    /**\n     * A docblock with } and { and the word function in it.\n     */\n    #[SomeAttribute(['a' => [1, 2]], name: 'x')]\n    #[Another]\n    public function update(Account \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.update');\n    }\n\n    public function delete(Account \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.delete');\n    } // one line, with a comment after it\n\n    #[Deprecated] public function restore(Account \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.restore');\n    }\n}\n");
});

it('B4: keeps every byte before the first replaced method and after the last, and the second class', function (): void {
    $handEdited = finProtectorHandEditedPolicy();

    [$out] = finProtectorForce($handEdited, 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect($out)->toStartWith(substr($handEdited, 0, (int) strpos($handEdited, '    final public function UPDATE')))
        ->and($out)->toEndWith(substr($handEdited, (int) strpos($handEdited, "\n\nclass SecondClassInTheSameFile")));
});

it('B5: hands back each replaced method whole, from its first modifier to its closing brace', function (): void {
    [, $old] = finProtectorForce(finProtectorHandEditedPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect($old['update'])->toStartWith('final public function UPDATE(')
        ->and($old['update'])->toEndWith("        };\n    }")
        ->and($old['delete'])->toBe('public function delete(Account $user, Post $post): bool { return false; }')
        ->and($old['restore'])->toBe("public function restore(Account \$user, Post \$post): bool\n    {\n        return true;\n    }");
});

it('B6: gives the same bytes when the forced result is forced again', function (): void {
    [$out] = finProtectorForce(finProtectorHandEditedPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    [$again] = finProtectorForce($out, 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect($again)->toBe($out);
});

it('B7: forces a CRLF copy into a result that is all CRLF and equals the LF result once folded', function (): void {
    $handEdited = finProtectorHandEditedPolicy();

    [$out] = finProtectorForce($handEdited, 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());
    [$outCrlf] = finProtectorForce(str_replace("\n", "\r\n", $handEdited), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect(finProtectorLineEnd($outCrlf))->toBe('crlf')
        ->and(str_replace("\r\n", "\n", $outCrlf))->toBe($out)
        ->and(finProtectorLint($outCrlf))->toBe('ok');
});

it('B8: leaves a forced CRLF result as it is when it is forced again', function (): void {
    [$outCrlf] = finProtectorForce(str_replace("\n", "\r\n", finProtectorHandEditedPolicy()), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    [$againCrlf] = finProtectorForce($outCrlf, 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect($againCrlf)->toBe($outCrlf);
});

it('B9: keeps the tabs of a copy indented with tabs when it is forced', function (): void {
    [$outTabs] = finProtectorForce(str_replace('    ', "\t", finProtectorHandEditedPolicy()), 'App\\Policies\\Blog\\PostPolicy', finProtectorForcedMethods());

    expect(finProtectorLint($outTabs))->toBe('ok')
        ->and($outTabs)->toContain("\tpublic function update(Account \$user, Post \$post): bool\n\t{\n\t\treturn \$user->can('blog.post.update');\n\t}\n");
});

it('B10: replaces one method and adds another in one pass', function (): void {
    $forced = finProtectorForcedMethods();
    $file = PhpFile::read(finProtectorHandEditedPolicy());
    $class = $file->find('App\\Policies\\Blog\\PostPolicy');

    $file->replaceMethod($class, 'update', $forced['update']);
    $file->addMethods($class, [$forced['publish']]);

    $both = $file->result();

    expect(finProtectorLint($both))->toBe('ok')
        ->and(substr_count($both, 'blog.post.publish'))->toBe(1)
        ->and(substr_count($both, "return \$user->can('blog.post.update');"))->toBe(1)
        ->and($both)->toContain("    #[Deprecated] public function restore(Account \$user, Post \$post): bool\n    {\n        return true;\n    }\n\n    public function publish(Account \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.publish');\n    }\n}\n\nclass SecondClassInTheSameFile");
});

// ---- C. imports -----------------------------------------------------------------------------------------------------

it('C1: puts an import after the last import of the file and not into a class body that uses traits', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Providers\\Filament;\n\nuse Filament\\PanelProvider;\n\nclass AdminPanelProvider extends PanelProvider\n{\n    use ConfiguresBranding;\n    use Another;\n}\n");

    $file->addImport('App\\Providers\\Filament', 'App\\Models\\User');

    $out = $file->result();

    expect($out)->toContain("use Filament\\PanelProvider;\nuse App\\Models\\User;\n\nclass AdminPanelProvider")
        ->and($out)->toContain("{\n    use ConfiguresBranding;\n    use Another;\n}")
        ->and(finProtectorLint($out))->toBe('ok');
});

it('C2: puts the first import after the namespace line, with a blank line on each side', function (): void {
    $file = PhpFile::read(finProtectorPolicyWithNoImports());

    $file->addImport('App\\Policies', 'App\\Models\\User');

    expect($file->result())->toBe("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n    use HandlesAuthorization;\n}\n");
});

it('C3: puts an import after the declare line of a file with no namespace', function (): void {
    $file = PhpFile::read("<?php\n\ndeclare(strict_types=1);\n\nclass PostPolicy\n{\n}\n");

    $file->addImport('', 'App\\Models\\User');

    $out = $file->result();

    expect($out)->toBe("<?php\n\ndeclare(strict_types=1);\n\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n}\n")
        ->and(finProtectorLint($out))->toBe('ok');
});

it('C4: reads a grouped import with an alias, and takes a function import for no class import', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\{Post, User as Account};\nuse function App\\Support\\helper;\nuse const App\\Support\\LIMIT;\n\nclass PostPolicy\n{\n}\n");

    expect($file->nameFor('App\\Policies', 'App\\Models\\Post'))->toBe('Post')
        ->and($file->nameFor('App\\Policies', 'App\\Models\\User'))->toBe('Account')
        ->and($file->nameFor('App\\Policies', 'App\\Support\\helper'))->toBeNull()
        ->and($file->nameFor('App\\Policies', 'App\\Models\\Comment'))->toBeNull();
});

it('C5: gives no name for a class whose short name another import has taken, and says the name is not free', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies\\News;\n\nuse App\\Models\\Blog\\Post;\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n}\n");

    expect($file->nameFor('App\\Policies\\News', 'App\\Models\\News\\Post'))->toBeNull()
        ->and($file->isFree('App\\Policies\\News', 'Post'))->toBeFalse()
        ->and($file->isFree('App\\Policies\\News', 'Comment'))->toBeTrue();
});

it('C6: takes a method typed with a full class name, and the result lints', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies\\News;\n\nuse App\\Models\\Blog\\Post;\nuse App\\Models\\User;\n\nclass PostPolicy\n{\n}\n");

    $file->addMethods($file->find('App\\Policies\\News\\PostPolicy'), [finProtectorPolicyMethod('update', 'User', '\\App\\Models\\News\\Post')]);

    $out = $file->result();

    expect(finProtectorLint($out))->toBe('ok')
        ->and($out)->toContain('public function update(User $user, \\App\\Models\\News\\Post $');
});

it('C7: needs no import for a class of the file\'s own namespace, and keeps the name of a class the file declares', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Models;\n\nclass PostPolicy\n{\n}\n");

    expect($file->nameFor('App\\Models', 'App\\Models\\Post'))->toBe('Post')
        ->and($file->isFree('App\\Models', 'PostPolicy'))->toBeFalse();
});

it('C8: ends an import added to a CRLF file in CRLF', function (): void {
    $file = PhpFile::read(str_replace("\n", "\r\n", finProtectorPolicyWithNoImports()));

    $file->addImport('App\\Policies', 'App\\Models\\User');

    $out = $file->result();

    expect(finProtectorLineEnd($out))->toBe('crlf')
        ->and(finProtectorLint($out))->toBe('ok')
        ->and($out)->toContain("namespace App\\Policies;\r\n\r\nuse App\\Models\\User;\r\n\r\nclass PostPolicy");
});

it('C9: joins an import to the imports of its own bracketed namespace, at their indentation', function (): void {
    $file = PhpFile::read(finProtectorHardFile());

    $file->addImport('App\\Policies\\Blog', 'App\\Models\\Comment');

    $out = $file->result();

    expect(finProtectorLint($out))->toBe('ok')
        ->and($out)->toContain("    use App\\Models\\User as Account;\n    use App\\Models\\Comment;\n");
});

it('C10: does not read the use of a closure outside a class as an import', function (): void {
    $file = PhpFile::read("<?php\n\n\$x = 1;\n\$f = function () use (\$x) { return \$x; };\n\nclass PostPolicy\n{\n}\n");

    expect($file->imports(''))->toBe([]);

    $file->addImport('', 'App\\Models\\User');

    expect($file->result())->toStartWith("<?php\n\nuse App\\Models\\User;\n\n\$x = 1;\n\$f = function () use (\$x) { return \$x; };\n");
});

it('C11: adds an import and a method in one pass', function (): void {
    $file = PhpFile::read(finProtectorPlainPolicy());

    $file->addImport('App\\Policies\\Blog', 'App\\Models\\Comment');
    $file->addMethods($file->find('App\\Policies\\Blog\\PostPolicy'), [finProtectorPolicyMethod('update')]);

    $out = $file->result();

    expect(finProtectorLint($out))->toBe('ok')
        ->and($out)->toContain("use App\\Models\\User;\nuse App\\Models\\Comment;\n\nclass PostPolicy")
        ->and($out)->toEndWith("    }\n\n    public function update(User \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.update');\n    }\n}\n");
});

// ---- What the package's editor does beyond the prototype ------------------------------------------------------------

it('hands back a result that does not parse as text, and says through parses() what PHP says of it', function (): void {
    $plain = finProtectorPlainPolicy();
    $file = PhpFile::read($plain);

    $file->addMethods($file->find('App\\Policies\\Blog\\PostPolicy'), ["public function update(User \$user): bool\n{\n    return true;"]);

    $out = $file->result();

    expect($out)->toBeString()
        ->and($out)->toContain("    public function update(User \$user): bool\n    {\n        return true;\n}\n")
        ->and(PhpFile::parses($out))->toBe("Unclosed '{' on line 9")
        ->and(PhpFile::parses($plain))->toBeNull()
        ->and(PhpFile::parses("<?php\nclass A { public function a() { return true } }\n"))->toBe('syntax error, unexpected token "}", expecting ";" on line 2');
});

it('words a file that does not parse as parses() does, with one line number and never two', function (): void {
    $missingBrace = "<?php\nnamespace App\\Policies;\nclass PostPolicy\n{\n    public function viewAny(\$u): bool\n    {\n        return true;\n\n}\n";
    $syntaxError = "<?php\nnamespace App\\Policies;\nclass PostPolicy\n{\n    public function viewAny(\$u): bool { return true }\n}\n";

    expect(PhpFile::read($missingBrace))->toBe("does not parse: Unclosed '{' on line 4")
        ->and(PhpFile::read($missingBrace))->toBe('does not parse: '.PhpFile::parses($missingBrace))
        ->and(PhpFile::read($syntaxError))->toBe('does not parse: syntax error, unexpected token "}", expecting ";" on line 5')
        ->and(PhpFile::read($syntaxError))->toBe('does not parse: '.PhpFile::parses($syntaxError));
});

it('gives a reason and throws nothing for a file PHP refuses while it parses, such as a modifier written twice', function (): void {
    $twice = "<?php\nclass PostPolicy\n{\n    public public function viewAny(\$u): bool { return true; }\n}\n";

    expect(PhpFile::read($twice))->toBeString()->toStartWith('does not parse: ')->toEndWith(' on line 4')
        ->and(PhpFile::parses($twice))->toBeString()->toEndWith(' on line 4');
});

it('gives a method as it is written, the same text a replacement hands back, and null for one the class does not write', function (): void {
    $file = PhpFile::read(finProtectorHandEditedPolicy());
    $class = $file->find('App\\Policies\\Blog\\PostPolicy');

    expect($file->methodText($class, 'delete'))->toBe('public function delete(Account $user, Post $post): bool { return false; }')
        ->and($file->methodText($class, 'update'))->toStartWith('final public function UPDATE(')
        ->and($file->methodText($class, 'update'))->toEndWith("        };\n    }")
        ->and($file->methodText($class, 'Restore'))->toBe("public function restore(Account \$user, Post \$post): bool\n    {\n        return true;\n    }")
        // foo and bar come from the trait, and publish is nowhere.
        ->and($file->methodText($class, 'foo'))->toBeNull()
        ->and($file->methodText($class, 'bar'))->toBeNull()
        ->and($file->methodText($class, 'publish'))->toBeNull();

    $before = $file->methodText($class, 'update');

    expect($file->replaceMethod($class, 'update', finProtectorPolicyMethod('update', 'Account')))->toBe($before)
        ->and($file->replaceMethod($class, 'publish', finProtectorPolicyMethod('publish', 'Account')))->toBeNull()
        ->and($file->result())->not->toContain('blog.post.publish');
});

it('leaves the file byte for byte as it was when a method is replaced by the text it was added from', function (string $code): void {
    $method = finProtectorPolicyMethod('publish', optional: true);

    [$added, $names] = finProtectorAddMissing($code, 'App\\Policies\\Blog\\PostPolicy', ['publish' => $method]);

    expect($names)->toBe(['publish']);

    $file = PhpFile::read($added);

    $old = $file->replaceMethod($file->find('App\\Policies\\Blog\\PostPolicy'), 'publish', $method);

    expect($old)->toBeString()->toStartWith('public function publish(User $user, ?Post $post = null): bool')
        ->and($file->result())->toBe($added)
        ->and($added)->not->toBe($code);
})->with([
    'LF and four blanks' => [finProtectorPlainPolicy()],
    'CRLF line ends' => [str_replace("\n", "\r\n", finProtectorPlainPolicy())],
    'tabs' => [str_replace('    ', "\t", finProtectorPlainPolicy())],
]);

it('reads the constant strings of one method as PHP reads them, and nothing from a comment, a docblock or another method', function (): void {
    $file = PhpFile::read(<<<'PHP_'
    <?php

    namespace App\Policies;

    class PostPolicy
    {
        // 'in.a.comment.above'
        /**
         * 'in.a.docblock'
         */
        public function update($user, $post): bool
        {
            // 'in.a.comment'
            /* 'in.a.block.comment' */
            return $user->can('blog.post.update')
                || $user->can("blog.post.manage")
                || $user->can('it\'s.mine')
                || $user->can('acme\\audit.entry')
                || $user->can("say \"hi\" to \$them\tnow")
                || $user->can('App\Models\Post')
                || $user->can("thing.{$post->kind}");
        }

        public function delete($user): bool
        {
            return $user->can('blog.post.delete');
        }
    }
    PHP_);

    $class = $file->find('App\\Policies\\PostPolicy');

    expect($file->strings($class, 'update'))->toBe(['blog.post.update', 'blog.post.manage', "it's.mine", 'acme\\audit.entry', "say \"hi\" to \$them\tnow", 'App\\Models\\Post'])
        ->and($file->strings($class, 'UPDATE'))->toBe($file->strings($class, 'update'))
        ->and($file->strings($class, 'delete'))->toBe(['blog.post.delete'])
        ->and($file->strings($class, 'restore'))->toBe([]);
});

it('reads a key with a quote and a key with a backslash as the registry reads them from a policy', function (): void {
    // As the two literals stand in a file, and the way PolicyInspector reads a literal today.
    $literals = ["'it\\'s.mine'", "'acme\\\\audit.entry'"];
    $asTheRegistryReads = array_map(fn (string $literal): string => stripcslashes(substr($literal, 1, -1)), $literals);

    $file = PhpFile::read("<?php\nclass PostPolicy\n{\n    public function view(\$user): bool\n    {\n        return \$user->can({$literals[0]}) || \$user->can({$literals[1]});\n    }\n}\n");

    expect($asTheRegistryReads)->toBe(["it's.mine", 'acme\\audit.entry'])
        ->and($file->strings($file->find('PostPolicy'), 'view'))->toBe($asTheRegistryReads);
});

it('gives the type each public method that is not static writes for its first parameter', function (): void {
    $file = PhpFile::read(<<<'PHP_'
    <?php

    namespace App\Policies;

    use App\Models\Post;
    use App\Models\User;
    use Illuminate\Foundation\Auth\User as AuthUser;

    class PostPolicy
    {
        public function before($user, string $ability): ?bool { return null; }

        public function viewAny(User $user): bool { return true; }

        public function view(AuthUser $authUser, Post $post): bool { return true; }

        public function update(\App\Models\User $user, Post $post): bool { return true; }

        public function delete(?User $user, Post $post): bool { return true; }

        function restore(User|AuthUser $user): bool { return true; }

        public function odd(#[SensitiveParameter] string $secret, int ...$rest): bool { return true; }

        public function byReference(array &$rows): bool { return true; }

        public function nothing(): bool { return true; }

        public static function make(User $user): self { return new self; }

        protected function helper(User $user): bool { return true; }

        private function owns(Post $post): bool { return true; }
    }
    PHP_);

    expect($file->firstParameterTypes($file->find('App\\Policies\\PostPolicy')))->toBe([
        'before' => null,
        'viewany' => 'User',
        'view' => 'AuthUser',
        'update' => '\\App\\Models\\User',
        'delete' => '?User',
        'restore' => 'User|AuthUser',
        'odd' => 'string',
        'byreference' => 'array',
    ]);
});

it('gives one distinct first parameter type for a class whose methods all write the same one, and several for a mixed class', function (): void {
    $same = PhpFile::read("<?php\nnamespace App\\Policies;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\nclass PostPolicy\n{\n    public function viewAny(AuthUser \$authUser): bool { return true; }\n\n    public function view(AuthUser \$authUser, \$post): bool { return true; }\n\n    private function owns(\$post): bool { return true; }\n}\n");
    $mixed = PhpFile::read("<?php\nnamespace App\\Policies;\nuse App\\Models\\User;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\nclass PostPolicy\n{\n    public function viewAny(AuthUser \$authUser): bool { return true; }\n\n    public function view(User \$user, \$post): bool { return true; }\n}\n");

    expect(array_values(array_unique($same->firstParameterTypes($same->find('App\\Policies\\PostPolicy')))))->toBe(['AuthUser'])
        ->and(array_values(array_unique($mixed->firstParameterTypes($mixed->find('App\\Policies\\PostPolicy')))))->toBe(['AuthUser', 'User']);
});

it('says of each method whether it is public, and lists its other modifiers as written', function (): void {
    $file = PhpFile::read(<<<'PHP_'
    <?php

    namespace App\Policies;

    abstract class PostPolicy
    {
        function bare($user): bool { return true; }

        public function shown($user): bool { return true; }

        private function hidden($user): bool { return true; }

        protected function guarded($user): bool { return true; }

        public static function made($user): bool { return true; }

        abstract protected function later($user): bool;

        final public function fixed($user): bool { return true; }

        static function loose($user): bool { return true; }
    }
    PHP_);

    $class = $file->find('App\\Policies\\PostPolicy');

    expect($class['modifiers'])->toBe(['abstract'])
        ->and(array_map(fn (array $method): bool => $method['public'], $class['methods']))->toBe([
            'bare' => true,
            'shown' => true,
            'hidden' => false,
            'guarded' => false,
            'made' => true,
            'later' => false,
            'fixed' => true,
            'loose' => true,
        ])
        ->and($class['methods']['bare']['modifiers'])->toBe([])
        ->and($class['methods']['shown']['modifiers'])->toBe(['public'])
        ->and($class['methods']['made']['modifiers'])->toBe(['public', 'static'])
        ->and($class['methods']['later']['modifiers'])->toBe(['abstract', 'protected'])
        ->and($class['methods']['later']['abstract'])->toBeTrue()
        ->and($class['methods']['fixed']['modifiers'])->toBe(['final', 'public'])
        ->and($class['methods']['fixed']['abstract'])->toBeFalse()
        ->and($class['methods']['fixed']['name'])->toBe('fixed')
        ->and($file->methodText($class, 'later'))->toBe('abstract protected function later($user): bool;');
});

it('adds a method to a policy a host keeps by hand: after the last method, in the place of the blank line, with no import', function (): void {
    $handKept = <<<'PHP_'
    <?php

    declare(strict_types=1);

    namespace App\Policies\FinMail;

    use FinityLabs\FinMail\Models\SentEmail;
    use Illuminate\Auth\Access\HandlesAuthorization;
    use Illuminate\Foundation\Auth\User as AuthUser;

    class SentEmailPolicy
    {
        use HandlesAuthorization;

        public function viewAny(AuthUser $authUser): bool
        {
            return $authUser->can('ViewAny:SentEmail');
        }

        public function view(AuthUser $authUser, SentEmail $sentEmail): bool
        {
            return $authUser->can('View:SentEmail');
        }

    }

    PHP_;

    $file = PhpFile::read($handKept);

    expect($file->nameFor('App\\Policies\\FinMail', 'Illuminate\\Foundation\\Auth\\User'))->toBe('AuthUser')
        ->and($file->nameFor('App\\Policies\\FinMail', 'FinityLabs\\FinMail\\Models\\SentEmail'))->toBe('SentEmail')
        ->and($file->find('App\\Policies\\FinMail\\SentEmailPolicy')['traits'])->toBe(['HandlesAuthorization']);

    $wanted = [
        'viewAny' => 'never used: the file has it',
        'view' => 'never used: the file has it',
        'resend' => "public function resend(AuthUser \$user, ?SentEmail \$sentEmail = null): bool\n{\n    return \$user->can('Resend:SentEmail');\n}",
    ];

    [$out, $added] = finProtectorAddMissing($handKept, 'App\\Policies\\FinMail\\SentEmailPolicy', $wanted);

    $upToTheLastMethod = substr($handKept, 0, (int) strpos($handKept, "\n\n}\n"));

    expect($added)->toBe(['resend'])
        ->and($out)->toBe($upToTheLastMethod."\n\n    public function resend(AuthUser \$user, ?SentEmail \$sentEmail = null): bool\n    {\n        return \$user->can('Resend:SentEmail');\n    }\n}\n")
        ->and(substr_count($out, "\nuse "))->toBe(substr_count($handKept, "\nuse "))
        ->and(finProtectorLint($out))->toBe('ok');

    [$again, $addedAgain] = finProtectorAddMissing($out, 'App\\Policies\\FinMail\\SentEmailPolicy', $wanted);

    expect($again)->toBe($out)
        ->and($addedAgain)->toBe([]);
});

it('says which class a type name stands for as the file writes it', function (string $written, ?string $class): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies\\FinMail;\n\nuse App\\Models;\nuse App\\Models\\{Post, Comment as Remark};\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass SentEmailPolicy\n{\n}\n");

    expect($file->classFor('App\\Policies\\FinMail', $written))->toBe($class);
})->with([
    'an alias' => ['AuthUser', 'Illuminate\\Foundation\\Auth\\User'],
    'an alias in other capitals' => ['authuser', 'Illuminate\\Foundation\\Auth\\User'],
    'an alias of a grouped import' => ['Remark', 'App\\Models\\Comment'],
    'an imported short name' => ['Post', 'App\\Models\\Post'],
    'a name with no import' => ['SentEmail', 'App\\Policies\\FinMail\\SentEmail'],
    'a name with a leading backslash' => ['\\App\\Models\\User', 'App\\Models\\User'],
    'a name whose first part is imported' => ['Models\\User', 'App\\Models\\User'],
    'a name whose first part is not imported' => ['Support\\Owner', 'App\\Policies\\FinMail\\Support\\Owner'],
    'a name relative to the namespace' => ['namespace\\Owner', 'App\\Policies\\FinMail\\Owner'],
    'a nullable type' => ['?AuthUser', null],
    'a union type' => ['AuthUser|Post', null],
    'an intersection type' => ['Countable&Traversable', null],
    'a type in brackets' => ['(Countable&Traversable)|null', null],
    'mixed' => ['mixed', null],
    'object' => ['object', null],
    'self' => ['self', null],
    'static' => ['static', null],
    'int' => ['int', null],
    'a built-in type in capitals' => ['Int', null],
    'nothing' => ['', null],
]);

it('takes a name with no import in a file with no namespace as it is', function (): void {
    $file = PhpFile::read("<?php\n\nuse App\\Models\\User as Account;\n\nclass PostPolicy\n{\n}\n");

    expect($file->classFor('', 'Post'))->toBe('Post')
        ->and($file->classFor('', 'Account'))->toBe('App\\Models\\User')
        ->and($file->classFor('', 'Models\\Post'))->toBe('Models\\Post');
});

it('says of a class whether it extends another and whether it implements an interface', function (string $declaration, bool $extends, bool $implements, array $traits): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\n{$declaration}\n");

    $class = $file->find('App\\Policies\\A');

    expect($class)->toBeArray()
        ->and($class['extends'])->toBe($extends)
        ->and($class['implements'])->toBe($implements)
        ->and($class['traits'])->toBe($traits);
})->with([
    'a class that extends' => ["class A extends B\n{\n}", true, false, []],
    'a class that implements' => ["class A implements C\n{\n}", false, true, []],
    'a class that does both' => ["class A extends B implements C, D\n{\n}", true, true, []],
    'a plain class' => ["class A\n{\n}", false, false, []],
    'a class that only uses a trait' => ["class A\n{\n    use T;\n}", false, false, ['T']],
    'a class that uses two traits with a block' => ["final class A\n{\n    use T, \\App\\U {\n        T::run insteadof \\App\\U;\n    }\n\n    public function extends(): bool { return true; }\n}", false, false, ['T', '\\App\\U']],
]);

// ---- Where the package's editor is firmer than the prototype --------------------------------------------------------

it('reads a method whole when one of its parameters carries an attribute', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n    public function __construct(#[Config('app.name')] private string \$name, private array \$rows = [1, 2])\n    {\n    }\n\n    public function view(#[SensitiveParameter] \$user): bool\n    {\n        return \$user->can('blog.post.view');\n    }\n}\n");

    $class = $file->find('App\\Policies\\PostPolicy');

    expect(array_keys($class['methods']))->toBe(['__construct', 'view'])
        ->and($file->methodText($class, '__construct'))->toBe("public function __construct(#[Config('app.name')] private string \$name, private array \$rows = [1, 2])\n    {\n    }")
        ->and($file->methodText($class, 'view'))->toBe("public function view(#[SensitiveParameter] \$user): bool\n    {\n        return \$user->can('blog.post.view');\n    }")
        ->and($file->strings($class, 'view'))->toBe(['blog.post.view'])
        ->and($file->firstParameterTypes($class))->toBe(['__construct' => 'string', 'view' => null]);
});

it('adds two imports in one pass as two lines in the order asked, and one import asked twice once', function (): void {
    $file = PhpFile::read(finProtectorPolicyWithNoImports());

    expect($file->nameFor('App\\Policies', 'App\\Models\\User'))->toBeNull()
        ->and($file->isFree('App\\Policies', 'User'))->toBeTrue();

    $file->addImport('App\\Policies', 'App\\Models\\User');
    $file->addImport('App\\Policies', '\\App\\Models\\Post');
    $file->addImport('App\\Policies', 'App\\Models\\User');

    $out = $file->result();

    expect($out)->toBe("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\User;\nuse App\\Models\\Post;\n\nclass PostPolicy\n{\n    use HandlesAuthorization;\n}\n")
        ->and(finProtectorLint($out))->toBe('ok')
        // The file now writes both by their short names, and neither name is free any more.
        ->and($file->nameFor('App\\Policies', 'App\\Models\\User'))->toBe('User')
        ->and($file->classFor('App\\Policies', 'Post'))->toBe('App\\Models\\Post')
        ->and($file->isFree('App\\Policies', 'User'))->toBeFalse()
        ->and($file->result())->toBe($out);

    $after = PhpFile::read(finProtectorPlainPolicy());

    $after->addImport('App\\Policies\\Blog', 'App\\Models\\Comment');
    $after->addImport('App\\Policies\\Blog', 'App\\Models\\Tag');
    $after->addImport('App\\Policies\\Blog', 'App\\Models\\User');
    $after->addImport('App\\Policies\\Blog', 'App\\Policies\\Blog\\Concerns');

    expect($after->result())->toContain("use App\\Models\\Blog\\Post;\nuse App\\Models\\User;\nuse App\\Models\\Comment;\nuse App\\Models\\Tag;\n\nclass PostPolicy")
        ->and(substr_count($after->result(), 'use App\\Models\\User;'))->toBe(1)
        ->and($after->result())->not->toContain('Concerns');
});

it('does not call a short name free when the file already writes it for a class of its own namespace', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Billing;\n\nclass InvoicePolicy\n{\n    public function view(User \$user, Invoice \$invoice): bool\n    {\n        return \$invoice->owner->is(\$user) && \$user->team?->plan !== null && Plan::current() !== null;\n    }\n\n    public function comment(User \$user): bool\n    {\n        return true;\n    }\n}\n");

    // An import of another User would change what view() asks for.
    expect($file->isFree('App\\Billing', 'User'))->toBeFalse()
        ->and($file->isFree('App\\Billing', 'user'))->toBeFalse()
        ->and($file->isFree('App\\Billing', 'Invoice'))->toBeFalse()
        ->and($file->isFree('App\\Billing', 'Plan'))->toBeFalse()
        ->and($file->classFor('App\\Billing', 'User'))->toBe('App\\Billing\\User')
        // A property, a method the class declares and a name that is nowhere take no class name.
        ->and($file->isFree('App\\Billing', 'Owner'))->toBeTrue()
        ->and($file->isFree('App\\Billing', 'Team'))->toBeTrue()
        ->and($file->isFree('App\\Billing', 'Comment'))->toBeTrue()
        ->and($file->isFree('App\\Billing', 'Post'))->toBeTrue();
});

it('gives no short name for a class of the file\'s own namespace once an import has taken that name', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Models;\n\nuse Vendor\\Blog\\Post;\n\nclass PostPolicy\n{\n}\n");

    expect($file->nameFor('App\\Models', 'App\\Models\\Post'))->toBeNull()
        ->and($file->nameFor('App\\Models', 'Vendor\\Blog\\Post'))->toBe('Post')
        ->and($file->nameFor('App\\Models', 'App\\Models\\Comment'))->toBe('Comment');
});

it('takes the trait line of an anonymous class at file level for no import', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\n\$helper = new class(fn (): array => ['{']) extends Base {\n    use Countable;\n};\n\nclass PostPolicy\n{\n}\n");

    expect($file->imports('App\\Policies'))->toBe([]);

    $file->addImport('App\\Policies', 'App\\Models\\User');

    $out = $file->result();

    expect($out)->toStartWith("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\User;\n\n\$helper = new class(")
        ->and($out)->toContain("    use Countable;\n};\n\nclass PostPolicy")
        ->and(finProtectorLint($out))->toBe('ok');
});

it('indents the first import of a bracketed namespace with a tab in a file that uses tabs', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies {\n\tclass PostPolicy\n\t{\n\t}\n}\n");

    $file->addImport('App\\Policies', 'App\\Models\\User');
    $file->addMethods($file->find('App\\Policies\\PostPolicy'), [finProtectorPolicyMethod('viewAny', model: null)]);

    $out = $file->result();

    expect($out)->toBe("<?php\n\nnamespace App\\Policies {\n\tuse App\\Models\\User;\n\n\tclass PostPolicy\n\t{\n\t\tpublic function viewAny(User \$user): bool\n\t\t{\n\t\t\treturn \$user->can('blog.post.viewAny');\n\t\t}\n\t}\n}\n")
        ->and(finProtectorLint($out))->toBe('ok');
});

it('adds the methods of two calls in one pass, in the order they were asked for', function (): void {
    $file = PhpFile::read(finProtectorPlainPolicy());
    $class = $file->find('App\\Policies\\Blog\\PostPolicy');

    $file->addMethods($class, [finProtectorPolicyMethod('update')]);
    $file->addMethods($class, []);
    $file->addMethods($class, [finProtectorPolicyMethod('publish', optional: true)]);

    expect($file->result())->toBe(finProtectorAddMissing(finProtectorPlainPolicy(), 'App\\Policies\\Blog\\PostPolicy', finProtectorWantedMethods())[0])
        ->and($file->result())->toBe($file->result());
});

it('keeps a docblock that stands directly above a method, and leaves it out of the method as written', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n    /**\n     * Whether the user may update the post.\n     */\n    public function update(\$user, \$post): bool\n    {\n        return \$post->author_id === \$user->id;\n    }\n}\n");
    $class = $file->find('App\\Policies\\PostPolicy');

    expect($file->methodText($class, 'update'))->toBe("public function update(\$user, \$post): bool\n    {\n        return \$post->author_id === \$user->id;\n    }");

    $file->replaceMethod($class, 'update', finProtectorPolicyMethod('update'));

    expect($file->result())->toBe("<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n    /**\n     * Whether the user may update the post.\n     */\n    public function update(User \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.update');\n    }\n}\n");
});

it('takes one level of indentation from what a member is indented by beyond its class line', function (): void {
    // A bracketed namespace whose content is not indented.
    $bracketed = "<?php\n\nnamespace App\\Policies {\n\nclass PostPolicy\n{\n    public function viewAny(\$user): bool\n    {\n        return true;\n    }\n}\n\n}\n";

    [$out] = finProtectorAddMissing($bracketed, 'App\\Policies\\PostPolicy', ['update' => finProtectorPolicyMethod('update')]);

    expect($out)->toEndWith("    }\n\n    public function update(User \$user, Post \$post): bool\n    {\n        return \$user->can('blog.post.update');\n    }\n}\n\n}\n");

    // A class that indents by two blanks.
    $twoBlanks = "<?php\n\nnamespace App\\Policies;\n\nclass PostPolicy\n{\n  public function viewAny(\$user): bool\n  {\n    return true;\n  }\n}\n";

    [$out] = finProtectorAddMissing($twoBlanks, 'App\\Policies\\PostPolicy', ['update' => finProtectorPolicyMethod('update')]);

    expect($out)->toEndWith("  }\n\n  public function update(User \$user, Post \$post): bool\n  {\n    return \$user->can('blog.post.update');\n  }\n}\n");
});

it('finds a class by its full name without regard to case or a leading backslash, and refuses a name the file declares twice', function (): void {
    $file = PhpFile::read(finProtectorHardFile());

    expect($file->find('\\app\\policies\\BLOG\\postpolicy'))->toBe($file->find('App\\Policies\\Blog\\PostPolicy'))
        ->and($file->find('App\\Other\\PostPolicy'))->toBeArray()
        ->and($file->find('App\\Other\\PostPolicy')['namespace'])->toBe('App\\Other')
        ->and(array_keys($file->find('App\\Other\\PostPolicy')['methods']))->toBe(['update'])
        ->and($file->find('PostPolicy'))->toBe('no class PostPolicy in the file');

    $twice = PhpFile::read("<?php\n\nif (PHP_VERSION_ID >= 80300) {\n    class PostPolicy\n    {\n    }\n} else {\n    class PostPolicy\n    {\n    }\n}\n");

    expect($twice)->toBeInstanceOf(PhpFile::class)
        ->and($twice->find('PostPolicy'))->toBe('more than one PostPolicy in the file');
});

it('adds no import to a namespace the file does not have', function (): void {
    $file = PhpFile::read(finProtectorPlainPolicy());

    $file->addImport('App\\Nowhere', 'App\\Models\\Comment');
    $file->addImport('App\\Policies\\Blog', '');

    expect($file->result())->toBe(finProtectorPlainPolicy())
        ->and($file->nameFor('App\\Nowhere', 'App\\Models\\Comment'))->toBeNull()
        ->and($file->classFor('App\\Nowhere', 'Comment'))->toBe('App\\Nowhere\\Comment')
        ->and($file->isFree('App\\Nowhere', 'Comment'))->toBeTrue();
});

it('gives the imports of a namespace by the alias each is written under', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\{Post, User as Account};\nuse Illuminate\\Auth\\Access\\Response;\nuse function App\\Support\\helper;\nuse function App\\Support\\{first, second as other};\nuse const App\\Support\\{ONE, TWO};\nuse App\\Support\\{function third, const THREE, Owner};\n\nclass PostPolicy\n{\n}\n");

    // A function or a constant import is no class import, however it is written.
    expect($file->imports('App\\Policies'))->toBe([
        'Post' => 'App\\Models\\Post',
        'Account' => 'App\\Models\\User',
        'Response' => 'Illuminate\\Auth\\Access\\Response',
        'Owner' => 'App\\Support\\Owner',
    ])
        ->and($file->imports('App\\Other'))->toBe([])
        ->and($file->isFree('App\\Policies', 'Owner'))->toBeFalse()
        ->and($file->classFor('App\\Policies', 'other'))->toBe('App\\Policies\\other');

    $file->addImport('App\\Policies', 'App\\Models\\Comment');

    expect($file->result())->toContain("use App\\Support\\{function third, const THREE, Owner};\nuse App\\Models\\Comment;\n\nclass PostPolicy");
});

it('lists the classes a file declares by their full names as written, in the order they stand in', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies\\Blog;\n\nfinal class PostPolicy\n{\n    public function make(): object\n    {\n        return new class {};\n    }\n}\n\nabstract class commentPolicy\n{\n}\n");

    expect($file->classes())->toBe(['App\\Policies\\Blog\\PostPolicy', 'App\\Policies\\Blog\\commentPolicy'])
        ->and(PhpFile::read("<?php\n\nclass PostPolicy\n{\n}\n")->classes())->toBe(['PostPolicy'])
        ->and(PhpFile::read("<?php\n\nnamespace One {\n    class First {}\n}\n\nnamespace Two {\n    class Second {}\n}\n")->classes())->toBe(['One\\First', 'Two\\Second']);
});

it('lists no interface, trait, enum or anonymous class among a file\'s classes, and nothing for a file without a class', function (): void {
    $file = PhpFile::read("<?php\n\nnamespace App\\Policies;\n\ninterface Decides {}\n\ntrait Owns {}\n\nenum Level {}\n\n\$policy = new class {};\n");

    expect($file->classes())->toBe([])
        ->and(PhpFile::read("<?php\n\nreturn ['PostPolicy' => PostPolicy::class];\n")->classes())->toBe([])
        ->and(PhpFile::read('')->classes())->toBe([]);
});

// ---- An import under an alias (Phase 10, round 2) --------------------------------------------------------------------

it('adds an import under an alias after the last import, and from then on has that alias as its name for the class', function (): void {
    $file = PhpFile::read(finProtectorPlainPolicy());

    expect($file->nameFor('App\\Policies\\Blog', 'Illuminate\\Foundation\\Auth\\User'))->toBeNull()
        ->and($file->isFree('App\\Policies\\Blog', 'AuthUser'))->toBeTrue();

    $file->addImport('App\\Policies\\Blog', '\\Illuminate\\Foundation\\Auth\\User', 'AuthUser');

    $out = $file->result();

    // One line more, after the file's last import. Every other byte is the file's own.
    expect($out)->toBe(str_replace("use App\\Models\\User;\n", "use App\\Models\\User;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n", finProtectorPlainPolicy()))
        ->and(finProtectorLint($out))->toBe('ok')
        // The alias is the file's name for the class, and the short name still means the class it meant.
        ->and($file->nameFor('App\\Policies\\Blog', 'Illuminate\\Foundation\\Auth\\User'))->toBe('AuthUser')
        ->and($file->nameFor('App\\Policies\\Blog', 'App\\Models\\User'))->toBe('User')
        ->and($file->classFor('App\\Policies\\Blog', 'AuthUser'))->toBe('Illuminate\\Foundation\\Auth\\User')
        ->and($file->classFor('App\\Policies\\Blog', 'User'))->toBe('App\\Models\\User')
        ->and($file->isFree('App\\Policies\\Blog', 'AuthUser'))->toBeFalse()
        ->and($file->imports('App\\Policies\\Blog'))->toBe([
            'Post' => 'App\\Models\\Blog\\Post',
            'User' => 'App\\Models\\User',
            'AuthUser' => 'Illuminate\\Foundation\\Auth\\User',
        ]);

    // Read again, the file has the class under that alias, and asking once more adds nothing.
    $again = PhpFile::read($out);

    $again->addImport('App\\Policies\\Blog', 'Illuminate\\Foundation\\Auth\\User', 'AuthUser');

    expect($again->nameFor('App\\Policies\\Blog', 'Illuminate\\Foundation\\Auth\\User'))->toBe('AuthUser')
        ->and($again->result())->toBe($out);
});

it('writes a plain import where no alias is given or the alias is the class\'s own short name, and nothing for a class the file has a name for', function (): void {
    $file = PhpFile::read(finProtectorPolicyWithNoImports());

    $file->addImport('App\\Policies', 'App\\Models\\User', 'User');
    $file->addImport('App\\Policies', 'App\\Models\\Post', null);
    $file->addImport('App\\Policies', 'App\\Models\\Tag', '');

    // The file has a name for each of these by now: an alias asked for one of them gets nothing.
    $file->addImport('App\\Policies', 'App\\Models\\User', 'Member');
    $file->addImport('App\\Policies', 'App\\Policies\\Rules', 'Checks');

    $out = $file->result();

    expect($out)->toBe("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\User;\nuse App\\Models\\Post;\nuse App\\Models\\Tag;\n\nclass PostPolicy\n{\n    use HandlesAuthorization;\n}\n")
        ->and(finProtectorLint($out))->toBe('ok')
        ->and($file->nameFor('App\\Policies', 'App\\Models\\User'))->toBe('User')
        ->and($file->isFree('App\\Policies', 'Member'))->toBeTrue()
        ->and($file->isFree('App\\Policies', 'Checks'))->toBeTrue();
});

it('puts an import under an alias where a plain one goes, in the file\'s own line ends and indentation', function (string $code, string $namespace, string $expected, string $inserted): void {
    $file = PhpFile::read($code);

    $file->addImport($namespace, 'Illuminate\\Foundation\\Auth\\User', 'AuthUser');

    $out = $file->result();

    expect($out)->toContain($expected)
        ->and(substr_count($out, 'use Illuminate\\Foundation\\Auth\\User as AuthUser;'))->toBe(1)
        // With the one line taken out again, the file is as it was.
        ->and(substr_count($out, $inserted))->toBe(1)
        ->and(str_replace($inserted, '', $out))->toBe($code)
        ->and(finProtectorLint($out))->toBe('ok');
})->with([
    'the first import of a file, after the namespace line' => [
        finProtectorPolicyWithNoImports(),
        'App\\Policies',
        "namespace App\\Policies;\n\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass PostPolicy",
        "\n\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;",
    ],
    'a CRLF file' => [
        str_replace("\n", "\r\n", finProtectorPlainPolicy()),
        'App\\Policies\\Blog',
        "use App\\Models\\User;\r\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\r\n\r\nclass PostPolicy",
        "\r\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;",
    ],
    'a bracketed namespace, at the indentation of its imports' => [
        finProtectorHardFile(),
        'App\\Policies\\Blog',
        "    use App\\Models\\User as Account;\n    use Illuminate\\Foundation\\Auth\\User as AuthUser;\n",
        "\n    use Illuminate\\Foundation\\Auth\\User as AuthUser;",
    ],
]);

it('adds an import under an alias and a method typed with it in one pass', function (): void {
    $file = PhpFile::read(finProtectorPlainPolicy());
    $class = $file->find('App\\Policies\\Blog\\PostPolicy');

    $file->addImport('App\\Policies\\Blog', 'Illuminate\\Foundation\\Auth\\User', 'AuthUser');
    $file->addMethods($class, ["public function update(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('blog.post.update');\n}"]);

    $out = $file->result();

    expect($out)->toContain("use App\\Models\\User;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass PostPolicy\n")
        ->and($out)->toEndWith("    }\n\n    public function update(AuthUser \$authUser, Post \$post): bool\n    {\n        return \$authUser->can('blog.post.update');\n    }\n}\n")
        // The file's own method is as it was.
        ->and($out)->toContain("    public function viewAny(User \$user): bool\n    {\n        return \$user->can('blog.post.viewAny');\n    }\n")
        ->and(finProtectorLint($out))->toBe('ok');
});
