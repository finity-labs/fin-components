<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Files;

use CompileError;
use FinityLabs\FinProtector\Enums\MethodShape;
use LogicException;
use PhpToken;

/**
 * A PHP file read as tokens, so that a method or an import can be put into
 * it without printing the file again. Every change is a splice at a byte
 * offset taken from a token, so every byte a change does not touch stays as
 * the file has it, with its own line ends, indentation and final newline.
 *
 * It knows nothing of policies and touches no disk: text goes in, and text
 * or a reason in words comes out.
 *
 * @phpstan-type MethodMap array{name: string, start: int, end: int, fn: int, modifiers: list<string>, public: bool, abstract: bool}
 * @phpstan-type ClassMap array{namespace: string, kind: string, name: string, fqcn: string, modifiers: list<string>, extends: bool, implements: bool, keyword: int, open: int, close: int, methods: array<string, MethodMap>, traits: list<string>}
 * @phpstan-type NamespaceBlock array{imports: array<string, string>, aliases: array<string, string>, lastUse: int|null, statementEnd: int|null, bracketOpen: int|null}
 * @phpstan-type Splice array{0: int, 1: int, 2: string}
 * @phpstan-type ListSpan array{return: int, open: int, close: int, elements: list<list<int>>, namespace: string}
 */
final class PhpFile
{
    /**
     * The type names that stand for no class.
     */
    private const BUILT_IN = ['array', 'bool', 'callable', 'false', 'float', 'int', 'iterable', 'mixed', 'never', 'null', 'object', 'parent', 'self', 'static', 'string', 'true', 'void'];

    /**
     * The tokens a class name is written as.
     */
    private const NAMES = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];

    /**
     * The line end the file uses: the more frequent one where it has both.
     */
    public readonly string $eol;

    /**
     * Whether the file has both line ends.
     */
    public readonly bool $mixedEol;

    /** @var list<PhpToken> */
    private array $tokens = [];

    /** @var list<ClassMap> every named class, interface, trait and enum of the file */
    private array $classes = [];

    /** @var array<string, NamespaceBlock> by namespace; imports and aliases by the alias in lower case */
    private array $namespaces = [];

    /** @var array<string, list<string>> the imports to add, by namespace, in the order they were asked for: each as it stands between `use` and the semicolon */
    private array $newImports = [];

    /** @var array<int, array{class: ClassMap, methods: list<string>}> the methods to add, by the position of the class's opening brace */
    private array $newMethods = [];

    /** @var array<string, array{class: ClassMap, span: MethodMap, method: string}> the methods to replace, by class and name */
    private array $replacements = [];

    /** @var list<array{class: string, name: string}> the entries to add to the list the file returns, in the order they were asked for: each class with the name it is written under */
    private array $newEntries = [];

    /** @var array<string, array{class: ClassMap, span: MethodMap, statements: list<string>}> the statements to add at the end of a method, by class and name */
    private array $newStatements = [];

    /** @var array<string, array{name: string, at: int, statements: list<string>}> the methods made for a statement, by class and name: where each stands among its class's new methods */
    private array $madeMethods = [];

    private function __construct(private readonly string $code)
    {
        $crlf = substr_count($code, "\r\n");
        $lf = substr_count($code, "\n") - $crlf;

        $this->eol = $crlf > $lf ? "\r\n" : "\n";
        $this->mixedEol = $crlf > 0 && $lf > 0;
    }

    /**
     * @return self|string the file, or the reason it cannot be read
     */
    public static function read(string $code): self|string
    {
        $file = new self($code);

        try {
            $file->tokens = PhpToken::tokenize($code, TOKEN_PARSE);
            $file->map();
        } catch (CompileError $error) {
            return 'does not parse: '.self::worded($error);
        } catch (LogicException $error) {
            return 'cannot be read: '.$error->getMessage();
        }

        return $file;
    }

    /**
     * Whether a text parses: null, or PHP's message with the line. A text
     * that parses can still fail to compile (one method twice, one parameter
     * name twice), and only PHP's lint finds that.
     */
    public static function parses(string $code): ?string
    {
        try {
            PhpToken::tokenize($code, TOKEN_PARSE);
        } catch (CompileError $error) {
            return self::worded($error);
        }

        return null;
    }

    /**
     * The map of one class of the file, found by its full name without
     * regard to case. An anonymous class is never found.
     *
     * In the map: `namespace`, `name` and `fqcn` as written; `kind`, always
     * "class"; the class's `modifiers` as written (abstract, final,
     * readonly); `extends` and `implements`, whether the class line has that
     * word; `traits`, the names the body uses, as written; `methods`, the
     * methods written in the class itself by name in lower case, each with
     * its `name` and its `modifiers` as written, whether it is `public` (no
     * visibility word counts as public) and whether it is `abstract`.
     *
     * The numbers are positions among the file's tokens and mean something
     * to this object only: `keyword`, `open` and `close` of the class, and
     * a method's `start` (its first modifier, or the function keyword), `fn`
     * and `end` (its closing brace, or the semicolon of an abstract one).
     *
     * @return array{namespace: string, kind: string, name: string, fqcn: string, modifiers: list<string>, extends: bool, implements: bool, keyword: int, open: int, close: int, methods: array<string, array{name: string, start: int, end: int, fn: int, modifiers: list<string>, public: bool, abstract: bool}>, traits: list<string>}|string the map, or the reason the class cannot be edited
     */
    public function find(string $class): array|string
    {
        $wanted = ltrim($class, '\\');
        $matches = array_values(array_filter($this->classes, static fn (array $found): bool => strcasecmp($found['fqcn'], $wanted) === 0));

        if ($matches === []) {
            return 'no class '.$class.' in the file';
        }

        if (count($matches) > 1) {
            return 'more than one '.$class.' in the file';
        }

        if ($matches[0]['kind'] !== 'class') {
            return $class.' is '.(in_array($matches[0]['kind'], ['interface', 'enum'], true) ? 'an ' : 'a ').$matches[0]['kind'].', not a class';
        }

        return $matches[0];
    }

    /**
     * The full names of the classes the file declares, as written and in
     * the order they stand in. An interface, a trait, an enum and an
     * anonymous class are no class here.
     *
     * @return list<string>
     */
    public function classes(): array
    {
        $names = [];

        foreach ($this->classes as $class) {
            if ($class['kind'] === 'class') {
                $names[] = $class['fqcn'];
            }
        }

        return $names;
    }

    /**
     * The class imports of a namespace, each under the alias it is written
     * with, an import that was added here included. Function and constant
     * imports are no class imports.
     *
     * @return array<string, string> alias => class
     */
    public function imports(string $namespace): array
    {
        $imports = [];

        foreach ($this->namespaces[$namespace]['imports'] ?? [] as $alias => $class) {
            $imports[$this->namespaces[$namespace]['aliases'][$alias]] = $class;
        }

        return $imports;
    }

    /**
     * How the file writes a class in one of its namespaces: the alias the
     * class is imported under, or its short name where it lives in that
     * namespace. Null where the file has no name for it: the caller then
     * adds an import if the short name is free, or writes the class in full
     * with a leading backslash.
     */
    public function nameFor(string $namespace, string $class): ?string
    {
        $class = ltrim($class, '\\');
        $block = $this->namespaces[$namespace] ?? null;

        foreach ($block['imports'] ?? [] as $alias => $imported) {
            if (strcasecmp($imported, $class) === 0) {
                return $block['aliases'][$alias];
            }
        }

        $short = self::shortName($class);

        if (strcasecmp(ltrim($namespace.'\\'.$short, '\\'), $class) !== 0) {
            return null;
        }

        // The class lives in this namespace, but an import has given its short name to another class.
        return isset($block['imports'][strtolower($short)]) ? null : $short;
    }

    /**
     * The other way round: the full name of the class a type name stands
     * for, as the file writes it in one of its namespaces. Null for what
     * names no single class: a nullable type, a union, an intersection, a
     * built-in type.
     */
    public function classFor(string $namespace, string $written): ?string
    {
        if (preg_match('/^\\\\?[A-Za-z_\x80-\xff][\w\x80-\xff]*(?:\\\\[A-Za-z_\x80-\xff][\w\x80-\xff]*)*$/', $written) !== 1) {
            return null;
        }

        if ($written[0] === '\\') {
            return substr($written, 1);
        }

        $parts = explode('\\', $written);
        $first = strtolower($parts[0]);

        if (count($parts) === 1) {
            if (in_array($first, self::BUILT_IN, true)) {
                return null;
            }
        } elseif ($first === 'namespace') {
            return ltrim($namespace.'\\'.implode('\\', array_slice($parts, 1)), '\\');
        }

        $imported = $this->namespaces[$namespace]['imports'][$first] ?? null;

        if ($imported === null) {
            return ltrim($namespace.'\\'.$written, '\\');
        }

        $parts[0] = $imported;

        return implode('\\', $parts);
    }

    /**
     * Whether a short name can be imported without meaning another class
     * anywhere in the file. It cannot where an import or a class of the
     * file has the name, nor where the file already writes it bare: there
     * it stands for a class of the file's own namespace, and an import
     * would make it stand for another. A name that follows an arrow, two
     * colons, `function` or `const` is a member and takes no class name.
     */
    public function isFree(string $namespace, string $short): bool
    {
        if (isset($this->namespaces[$namespace]['imports'][strtolower($short)])) {
            return false;
        }

        foreach ($this->tokens as $index => $token) {
            if (! $token->is(T_STRING) || strcasecmp($token->text, $short) !== 0) {
                continue;
            }

            $previous = $this->previousCode($index);

            if ($previous === null || ! $this->tokens[$previous]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Asks for `use Class;` at the file level of a namespace: after its last
     * import, else after the namespace line, else after a declare line or
     * the opening tag. Never inside a class body. A class the file already
     * has a name for, and a namespace the file does not have, get nothing.
     *
     * With an alias the line is `use Class as Alias;`, and the alias is the
     * file's name for the class from then on. An alias that is the class's
     * own short name is no alias.
     *
     * The caller asks isFree() for the name first: a taken name is imported
     * as asked, and that file does not compile.
     */
    public function addImport(string $namespace, string $class, ?string $alias = null): void
    {
        $class = ltrim($class, '\\');

        if ($class === '' || ! isset($this->namespaces[$namespace]) || $this->nameFor($namespace, $class) !== null) {
            return;
        }

        $short = self::shortName($class);
        $name = $alias === null || $alias === '' ? $short : $alias;

        if (! isset($this->namespaces[$namespace]['imports'][strtolower($name)])) {
            $this->namespaces[$namespace]['imports'][strtolower($name)] = $class;
            $this->namespaces[$namespace]['aliases'][strtolower($name)] = $name;
        }

        $this->newImports[$namespace][] = $name === $short ? $class : $class.' as '.$name;
    }

    /**
     * Asks for methods before the class's closing brace, after whatever the
     * body ends with, in the file's indentation and line ends.
     *
     * @param  ClassMap  $class  as find() gave it
     * @param  list<string>  $methods  each written from column 0 with "\n" and four blanks a level
     */
    public function addMethods(array $class, array $methods): void
    {
        if ($methods === []) {
            return;
        }

        $this->newMethods[$class['open']] ??= ['class' => $class, 'methods' => []];

        foreach ($methods as $method) {
            $this->newMethods[$class['open']]['methods'][] = $method;
        }
    }

    /**
     * Asks for a method to be replaced whole, from its first modifier to
     * its closing brace. What stands above it stays: a comment, a docblock,
     * an attribute.
     *
     * @param  ClassMap  $class  as find() gave it
     * @param  string  $method  written from column 0 with "\n" and four blanks a level
     *
     * @return string|null the method as it stands, or null where the class does not write it: nothing is replaced then
     */
    public function replaceMethod(array $class, string $name, string $method): ?string
    {
        $span = $class['methods'][strtolower($name)] ?? null;

        if ($span === null) {
            return null;
        }

        $this->replacements[$class['open'].':'.strtolower($name)] = ['class' => $class, 'span' => $span, 'method' => $method];

        return $this->spanText($span);
    }

    /**
     * A method as it is written in the file, from its first modifier to its
     * closing brace: the text replaceMethod() hands back. Null for a method
     * the class does not write itself, such as an inherited one or a
     * trait's.
     *
     * @param  ClassMap  $class  as find() gave it
     */
    public function methodText(array $class, string $name): ?string
    {
        $span = $class['methods'][strtolower($name)] ?? null;

        return $span === null ? null : $this->spanText($span);
    }

    /**
     * Every constant string in a method's own lines, each as PHP reads the
     * literal. Nothing from a comment, a docblock or an attribute above the
     * method, and nothing a string builds from a variable.
     *
     * @param  ClassMap  $class  as find() gave it
     *
     * @return list<string>
     */
    public function strings(array $class, string $name): array
    {
        $span = $class['methods'][strtolower($name)] ?? null;
        $strings = [];

        if ($span === null) {
            return $strings;
        }

        for ($i = $span['start']; $i <= $span['end']; $i++) {
            if ($this->tokens[$i]->is(T_CONSTANT_ENCAPSED_STRING)) {
                $strings[] = self::literal($this->tokens[$i]->text);
            }
        }

        return $strings;
    }

    /**
     * What a method does, told from its tokens: one check of one constant
     * key on its first parameter, an answer of true, or anything else.
     * Blanks, comments and docblocks play no part. The first two are the
     * whole body or they are not that shape: a condition, a second argument
     * or a second statement makes it anything else, and so does a method
     * with no body. `checks` is the key of a single check, as PHP reads the
     * literal. Null for a method the class does not write itself.
     *
     * @param  ClassMap  $class  as find() gave it
     *
     * @return array{shape: MethodShape, checks: string|null}|null
     */
    public function shapeOf(array $class, string $name): ?array
    {
        $span = $class['methods'][strtolower($name)] ?? null;

        if ($span === null) {
            return null;
        }

        $other = ['shape' => MethodShape::Other, 'checks' => null];

        if ($this->tokens[$span['end']]->text !== '}') {
            return $other;
        }

        $open = $this->bodyOpen($span['fn']);
        $body = [];

        for ($i = $open + 1; $i < $span['end']; $i++) {
            if (! $this->tokens[$i]->isIgnorable()) {
                $body[] = $this->tokens[$i];
            }
        }

        if (count($body) === 3 && $body[0]->is(T_RETURN) && strcasecmp($body[1]->text, 'true') === 0 && $body[2]->text === ';') {
            return ['shape' => MethodShape::Yes, 'checks' => null];
        }

        $user = $this->firstParameterName($span['fn'], $open);

        $isOneCheck = $user !== null
            && count($body) === 8
            && $body[0]->is(T_RETURN)
            && $body[1]->is(T_VARIABLE) && $body[1]->text === $user
            && $body[2]->is(T_OBJECT_OPERATOR)
            && $body[3]->is(T_STRING) && strcasecmp($body[3]->text, 'can') === 0
            && $body[4]->text === '('
            && $body[5]->is(T_CONSTANT_ENCAPSED_STRING)
            && $body[6]->text === ')'
            && $body[7]->text === ';';

        return $isOneCheck ? ['shape' => MethodShape::OneCheck, 'checks' => self::literal($body[5]->text)] : $other;
    }

    /**
     * The type each public method that is not static writes for its first
     * parameter, as written (`User`, `AuthUser`, `\App\Models\User`,
     * `?User`), or null where the parameter has no type. A method with no
     * parameter is left out.
     *
     * @param  ClassMap  $class  as find() gave it
     *
     * @return array<string, string|null> by method name in lower case
     */
    public function firstParameterTypes(array $class): array
    {
        $types = [];

        foreach ($class['methods'] as $name => $method) {
            if (! $method['public'] || in_array('static', $method['modifiers'], true)) {
                continue;
            }

            $type = $this->firstParameterType($method);

            if ($type !== false) {
                $types[$name] = $type;
            }
        }

        return $types;
    }

    /**
     * The classes each public method that is not static types its second
     * parameter as, each in full as classFor() gives it, in the order
     * written: one for a plain or a nullable type, each class of a union or
     * of an intersection. An empty list where the parameter has no type or
     * a built-in one, and where the method has fewer than two parameters.
     *
     * @param  ClassMap  $class  as find() gave it
     *
     * @return array<string, list<string>> by method name in lower case
     */
    public function secondParameterTypes(array $class): array
    {
        $types = [];

        foreach ($class['methods'] as $name => $method) {
            if (! $method['public'] || in_array('static', $method['modifiers'], true)) {
                continue;
            }

            $types[$name] = $this->parameterClasses($class['namespace'], $method, 1);
        }

        return $types;
    }

    /**
     * The static calls of one method on one of the classes given, anywhere
     * in the class, in the order they stand: `Name::method(` where the name
     * stands for one of the classes, by an import, an alias, a name whose
     * first part is imported, or the full name with or without a leading
     * backslash. A bare name with no import stands for a class of the
     * file's namespace, so it is a global class only in a file that
     * declares no namespace.
     *
     * Each call comes with the classes its arguments name, in the order
     * written: `Name::class` in full, a constant string as the name without
     * a leading backslash. A call with any other argument is listed as not
     * read and with no classes: nothing is guessed. A call on an object, on
     * a member, on self, static or parent is no call of the classes given.
     *
     * @param  ClassMap  $class  as find() gave it
     * @param  list<string>  $targets  the full names the call's class may stand for
     *
     * @return list<array{read: bool, classes: list<string>}>
     */
    public function staticCalls(array $class, array $targets, string $method): array
    {
        $wanted = array_map(static fn (string $target): string => strtolower(ltrim($target, '\\')), $targets);
        $calls = [];

        for ($i = $class['open'] + 1; $i < $class['close']; $i++) {
            if (! $this->tokens[$i]->is(T_STRING) || strcasecmp($this->tokens[$i]->text, $method) !== 0) {
                continue;
            }

            $colons = $this->previousCode($i);
            $open = $this->nextCode($i);

            if ($colons === null || $open === null || ! $this->tokens[$colons]->is(T_DOUBLE_COLON) || $this->tokens[$open]->id !== ord('(')) {
                continue;
            }

            $called = $this->calledClass($class['namespace'], $colons);

            if ($called === null || ! in_array(strtolower($called), $wanted, true)) {
                continue;
            }

            $classes = [];

            foreach ($this->split($open, $this->closing($open)) as $argument) {
                $named = $this->classNamed($class['namespace'], $argument);

                if ($named === null) {
                    $classes = null;

                    break;
                }

                $classes[] = $named['class'];
            }

            $calls[] = ['read' => $classes !== null, 'classes' => $classes ?? []];
        }

        return $calls;
    }

    /**
     * The classes the one list the file returns names, in the order they
     * stand: an entry written `Name::class` in full, a constant string as
     * the name without a leading backslash, and after them each entry asked
     * for through addToList(). An entry under a key counts by its value. An
     * entry that names no class this way is passed over: a spread, a call,
     * a variable.
     *
     * The list is the value of the file's one return statement, written out
     * in square brackets or with `array(`, with nothing around it and
     * nothing after it. What a function in the file returns is the
     * function's own.
     *
     * @return list<string>|string the classes, or the reason the list cannot be read
     */
    public function returnedList(): array|string
    {
        $list = $this->listSpan();

        if (is_string($list)) {
            return $list;
        }

        return [...array_column($this->namedIn($list), 'class'), ...array_column($this->newEntries, 'class')];
    }

    /**
     * Asks for one more entry in the list the file returns, after the last
     * one and written as the file writes its own: a short name, with a
     * `use` line after the last one, where the entries are short names
     * under `use` lines; the full name where they are full names, with a
     * leading backslash where they have one. An empty list gets the full
     * name. The full name with a leading backslash is written wherever
     * another spelling could mean another class: entries in more than one
     * style, a namespace line, an import that has the name's first part, a
     * short name that is taken.
     *
     * The entry stands on a line of its own at the last entry's
     * indentation, and the last entry gets a comma where it has none. In a
     * list on one line it follows the last entry on that line. A class the
     * list names already, in any spelling, is not added again.
     *
     * @return string|null null when the class is in the result, else the reason the list cannot be read
     */
    public function addToList(string $class): ?string
    {
        $class = ltrim($class, '\\');
        $list = $this->listSpan();

        if (is_string($list)) {
            return $list;
        }

        $named = $this->namedIn($list);

        foreach ([...array_column($named, 'class'), ...array_column($this->newEntries, 'class')] as $listed) {
            if (strcasecmp($listed, $class) === 0) {
                return null;
            }
        }

        $this->newEntries[] = ['class' => $class, 'name' => $this->nameInList($list['namespace'], array_column($named, 'style'), $class)];

        return null;
    }

    /**
     * Asks for one statement at the end of a method's body, before its
     * closing brace, at the indentation of the body's first line, or one
     * level in from the method where the body is empty. Where the class
     * writes no such method, the method is made, public and returning void,
     * with the statement as its body, and goes where addMethods() puts a
     * method. Several statements for one method follow each other in the
     * order asked.
     *
     * A method with no body is refused, and so is one that returns anywhere
     * in its own lines: what is added after a return may never run. A
     * return inside a function the method holds is that function's own.
     *
     * @param  ClassMap  $class  as find() gave it
     * @param  string  $statement  written from column 0 with "\n" and four blanks a level
     *
     * @return string|null null when the statement is in the result, else the reason
     */
    public function addStatement(array $class, string $method, string $statement): ?string
    {
        $key = $class['open'].':'.strtolower($method);
        $span = $class['methods'][strtolower($method)] ?? null;

        if ($span === null) {
            $this->newMethods[$class['open']] ??= ['class' => $class, 'methods' => []];
            $this->madeMethods[$key] ??= ['name' => $method, 'at' => count($this->newMethods[$class['open']]['methods']), 'statements' => []];
            $this->madeMethods[$key]['statements'][] = $statement;

            // The made method keeps its place among the class's new methods, and is written again with each statement.
            $this->newMethods[$class['open']]['methods'][$this->madeMethods[$key]['at']] = self::madeMethod($this->madeMethods[$key]['name'], $this->madeMethods[$key]['statements']);

            return null;
        }

        if ($this->tokens[$span['end']]->id === ord(';')) {
            return $span['name'].'() has no body';
        }

        if ($this->returnsIn($this->bodyOpen($span['fn']), $span['end'])) {
            return $span['name'].'() returns before its end';
        }

        $this->newStatements[$key] ??= ['class' => $class, 'span' => $span, 'statements' => []];
        $this->newStatements[$key]['statements'][] = $statement;

        return null;
    }

    /**
     * The text with everything asked for put in. Whether it still parses is
     * a question for parses(): this hands back what it made.
     */
    public function result(): string
    {
        $splices = [];

        foreach ($this->newImports as $namespace => $imports) {
            $splice = $this->importSplice((string) $namespace, $imports);

            if ($splice !== null) {
                $splices[] = $splice;
            }
        }

        foreach ($this->replacements as $replacement) {
            $splices[] = $this->replacementSplice($replacement['class'], $replacement['span'], $replacement['method']);
        }

        foreach ($this->newMethods as $added) {
            $splices[] = $this->methodsSplice($added['class'], $added['methods']);
        }

        foreach ($this->newStatements as $added) {
            $splices[] = $this->statementsSplice($added['class'], $added['span'], $added['statements']);
        }

        foreach ($this->listSplices() as $splice) {
            $splices[] = $splice;
        }

        // From the back, so that an offset is never moved by a change before it.
        usort($splices, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        $code = $this->code;

        foreach ($splices as [$offset, $length, $text]) {
            $code = substr($code, 0, $offset).$text.substr($code, $offset + $length);
        }

        return $code;
    }

    /**
     * PHP's message for a text it does not parse, with the line. Some
     * messages name the line themselves, and those get no second one.
     */
    private static function worded(CompileError $error): string
    {
        $message = $error->getMessage();

        return preg_match('/ on line \d+$/', $message) === 1 ? $message : $message.' on line '.$error->getLine();
    }

    private static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    /**
     * A constant string as PHP reads it, from the literal as written.
     */
    private static function literal(string $text): string
    {
        if ($text[0] === 'b' || $text[0] === 'B') {
            $text = substr($text, 1);
        }

        $body = substr($text, 1, -1);

        if ($text[0] === "'") {
            return strtr($body, ['\\\\' => '\\', "\\'" => "'"]);
        }

        return (string) preg_replace_callback(
            '/\\\\(?:([nrtvef\\\\$"])|([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|u\{([0-9A-Fa-f]+)\})/',
            static fn (array $found): string => match (true) {
                ($found[4] ?? '') !== '' => (string) mb_chr((int) hexdec($found[4]), 'UTF-8'),
                ($found[3] ?? '') !== '' => chr((int) hexdec($found[3])),
                ($found[2] ?? '') !== '' => chr((int) octdec($found[2]) & 0xFF),
                default => ['n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f"][$found[1]] ?? $found[1],
            },
            $body,
        );
    }

    /**
     * The next token after $index that is code, or null at the end.
     */
    private function nextCode(int $index): ?int
    {
        for ($i = $index + 1, $count = count($this->tokens); $i < $count; $i++) {
            if (! $this->tokens[$i]->isIgnorable()) {
                return $i;
            }
        }

        return null;
    }

    /**
     * The last token before $index that is code, or null at the start.
     */
    private function previousCode(int $index): ?int
    {
        for ($i = $index - 1; $i >= 0; $i--) {
            if (! $this->tokens[$i]->isIgnorable()) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Whether a token opens a pair of braces. A variable written into a
     * string in braces opens with a token of its own and closes with a
     * plain brace.
     */
    private static function opensBraces(PhpToken $token): bool
    {
        return $token->id === ord('{') || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]);
    }

    /**
     * Whether a token opens a pair of round or square brackets. An
     * attribute opens with a token of its own and closes with a plain one.
     */
    private static function opensBrackets(PhpToken $token): bool
    {
        return $token->text === '(' || $token->text === '[' || $token->is(T_ATTRIBUTE);
    }

    private static function closesBrackets(PhpToken $token): bool
    {
        return $token->text === ')' || $token->text === ']';
    }

    /**
     * The position of the brace that closes the one at $open.
     *
     * @throws LogicException where there is none, which a text that parsed does not do
     */
    private function matching(int $open): int
    {
        $depth = 0;

        for ($i = $open, $count = count($this->tokens); $i < $count; $i++) {
            if (self::opensBraces($this->tokens[$i])) {
                $depth++;
            } elseif ($this->tokens[$i]->id === ord('}') && --$depth === 0) {
                return $i;
            }
        }

        throw new LogicException('its braces do not pair up');
    }

    /**
     * The position of the first opening brace from $from on that stands in
     * no brackets: the brace a class body or a method body opens with.
     *
     * @throws LogicException where there is none
     */
    private function bodyOpen(int $from): int
    {
        $depth = 0;

        for ($i = $from, $count = count($this->tokens); $i < $count; $i++) {
            $token = $this->tokens[$i];

            if (self::opensBrackets($token)) {
                $depth++;
            } elseif (self::closesBrackets($token)) {
                $depth--;
            } elseif ($depth === 0 && $token->id === ord('{')) {
                return $i;
            }
        }

        throw new LogicException('a class has no body');
    }

    /**
     * Whether a token opens a pair of brackets of any kind. Told by what
     * the token is and not by its text: a bracket that is text inside a
     * string with a variable in it opens nothing.
     */
    private static function opens(PhpToken $token): bool
    {
        return self::opensBraces($token) || $token->id === ord('(') || $token->id === ord('[') || $token->is(T_ATTRIBUTE);
    }

    private static function closes(PhpToken $token): bool
    {
        return $token->id === ord('}') || $token->id === ord(')') || $token->id === ord(']');
    }

    /**
     * The position of the bracket of any kind that closes the one at $open.
     *
     * @throws LogicException where there is none, which a text that parsed does not do
     */
    private function closing(int $open): int
    {
        $depth = 0;

        for ($i = $open, $count = count($this->tokens); $i < $count; $i++) {
            if (self::opens($this->tokens[$i])) {
                $depth++;
            } elseif (self::closes($this->tokens[$i]) && --$depth === 0) {
                return $i;
            }
        }

        throw new LogicException('its brackets do not pair up');
    }

    /**
     * What stands between two brackets, cut at the commas of that level:
     * each part as the positions of its code tokens. The entries of a list,
     * the arguments of a call, the parameters of a method.
     *
     * @return list<list<int>>
     */
    private function split(int $open, int $close): array
    {
        $parts = [];
        $part = [];
        $depth = 0;

        for ($i = $open + 1; $i < $close; $i++) {
            $token = $this->tokens[$i];

            if ($token->isIgnorable()) {
                continue;
            }

            if (self::opens($token)) {
                $depth++;
            } elseif (self::closes($token)) {
                $depth--;
            } elseif ($depth === 0 && $token->id === ord(',')) {
                if ($part !== []) {
                    $parts[] = $part;
                }

                $part = [];

                continue;
            }

            $part[] = $i;
        }

        if ($part !== []) {
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * Reads the namespaces with their imports, and every named class with
     * its methods. The body of a class, named or not, is passed over whole
     * at this level, so a trait line in it is never taken for an import.
     */
    private function map(): void
    {
        $tokens = $this->tokens;
        $count = count($tokens);
        $namespace = '';
        $namespaceClose = null;
        $this->namespaces[''] = ['imports' => [], 'aliases' => [], 'lastUse' => null, 'statementEnd' => null, 'bracketOpen' => null];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($i === $namespaceClose) {
                $namespace = '';
                $namespaceClose = null;

                continue;
            }

            if ($token->is(T_NAMESPACE)) {
                $next = $this->nextCode($i);
                $name = '';

                if ($next !== null && $tokens[$next]->is([T_STRING, T_NAME_QUALIFIED])) {
                    $name = $tokens[$next]->text;
                    $next = $this->nextCode($next);
                }

                if ($next === null) {
                    break;
                }

                $namespace = $name;
                $bracketed = $tokens[$next]->id === ord('{');
                $this->namespaces[$namespace] ??= ['imports' => [], 'aliases' => [], 'lastUse' => null, 'statementEnd' => null, 'bracketOpen' => null];
                $this->namespaces[$namespace]['statementEnd'] = $bracketed ? null : $next;
                $this->namespaces[$namespace]['bracketOpen'] = $bracketed ? $next : null;
                $namespaceClose = $bracketed ? $this->matching($next) : null;
                $i = $next;

                continue;
            }

            if ($token->is(T_USE)) {
                $after = $this->nextCode($i);

                if ($after !== null && $tokens[$after]->text === '(') {
                    continue;
                }

                $text = '';

                for ($end = $i + 1; $end < $count && $tokens[$end]->text !== ';'; $end++) {
                    $text .= $tokens[$end]->isIgnorable() ? ' ' : $tokens[$end]->text;
                }

                foreach (self::importsIn(trim($text)) as $alias => $class) {
                    $this->namespaces[$namespace]['imports'][strtolower($alias)] = $class;
                    $this->namespaces[$namespace]['aliases'][strtolower($alias)] = $alias;
                }

                $this->namespaces[$namespace]['lastUse'] = $end;
                $i = $end;

                continue;
            }

            if (! $token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) {
                continue;
            }

            $previous = $this->previousCode($i);

            if ($previous !== null && $tokens[$previous]->is(T_DOUBLE_COLON)) {
                continue;
            }

            $nameAt = $this->nextCode($i);

            if ($nameAt === null) {
                break;
            }

            if (! $tokens[$nameAt]->is(T_STRING)) {
                $i = $this->matching($this->bodyOpen($i));

                continue;
            }

            $open = $this->bodyOpen($nameAt);
            $close = $this->matching($open);
            $modifiers = [];

            for ($j = $i - 1; $j >= 0; $j--) {
                if ($tokens[$j]->isIgnorable()) {
                    continue;
                }

                if (! $tokens[$j]->is([T_ABSTRACT, T_FINAL, T_READONLY])) {
                    break;
                }

                array_unshift($modifiers, strtolower($tokens[$j]->text));
            }

            $extends = false;
            $implements = false;

            for ($j = $nameAt + 1; $j < $open; $j++) {
                $extends = $extends || $tokens[$j]->is(T_EXTENDS);
                $implements = $implements || $tokens[$j]->is(T_IMPLEMENTS);
            }

            [$methods, $traits] = $this->members($open, $close);

            $this->classes[] = [
                'namespace' => $namespace,
                'kind' => strtolower($token->text),
                'name' => $tokens[$nameAt]->text,
                'fqcn' => ltrim($namespace.'\\'.$tokens[$nameAt]->text, '\\'),
                'modifiers' => $modifiers,
                'extends' => $extends,
                'implements' => $implements,
                'keyword' => $i,
                'open' => $open,
                'close' => $close,
                'methods' => $methods,
                'traits' => $traits,
            ];

            $i = $close;
        }
    }

    /**
     * The methods a class body writes and the traits it uses. A method's
     * span runs from its first modifier, or from the function keyword, to
     * its closing brace, so what stands above it is not part of it.
     *
     * @return array{0: array<string, MethodMap>, 1: list<string>}
     */
    private function members(int $open, int $close): array
    {
        $tokens = $this->tokens;
        $methods = [];
        $traits = [];

        for ($i = $open + 1; $i < $close; $i++) {
            $token = $tokens[$i];

            if (self::opensBraces($token)) {
                $i = $this->matching($i);

                continue;
            }

            if ($token->is(T_USE)) {
                for ($j = $i + 1; $j < $close; $j++) {
                    if ($tokens[$j]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])) {
                        $traits[] = $tokens[$j]->text;
                    }

                    if ($tokens[$j]->text === ';') {
                        break;
                    }

                    if ($tokens[$j]->id === ord('{')) {
                        $j = $this->matching($j);

                        break;
                    }
                }

                $i = $j;

                continue;
            }

            if (! $token->is(T_FUNCTION)) {
                continue;
            }

            $nameAt = $this->nextCode($i);

            if ($nameAt !== null && $tokens[$nameAt]->text === '&') {
                $nameAt = $this->nextCode($nameAt);
            }

            if ($nameAt === null || ! $tokens[$nameAt]->is(T_STRING)) {
                continue;
            }

            $start = $i;
            $modifiers = [];

            for ($j = $i - 1; $j > $open; $j--) {
                if ($tokens[$j]->isIgnorable()) {
                    continue;
                }

                if (! $tokens[$j]->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT])) {
                    break;
                }

                array_unshift($modifiers, strtolower($tokens[$j]->text));
                $start = $j;
            }

            $end = $this->memberEnd($nameAt, $close);

            if ($end === null) {
                continue;
            }

            $methods[strtolower($tokens[$nameAt]->text)] = [
                'name' => $tokens[$nameAt]->text,
                'start' => $start,
                'end' => $end,
                'fn' => $i,
                'modifiers' => $modifiers,
                'public' => ! in_array('private', $modifiers, true) && ! in_array('protected', $modifiers, true),
                'abstract' => in_array('abstract', $modifiers, true),
            ];

            $i = $end;
        }

        return [$methods, $traits];
    }

    /**
     * Where the method named at $nameAt ends: the brace that closes its
     * body, or the semicolon of one that has none.
     */
    private function memberEnd(int $nameAt, int $close): ?int
    {
        $depth = 0;

        for ($i = $nameAt; $i < $close; $i++) {
            $token = $this->tokens[$i];

            if (self::opensBrackets($token)) {
                $depth++;
            } elseif (self::closesBrackets($token)) {
                $depth--;
            } elseif ($depth === 0 && $token->text === ';') {
                return $i;
            } elseif ($depth === 0 && $token->id === ord('{')) {
                return $this->matching($i);
            }
        }

        return null;
    }

    /**
     * The class imports of one use statement, without its `use` and its
     * semicolon: "A\B", "A\B as C", "A\{B, C as D}" and "A\B, C\D".
     *
     * @return array<string, string> alias as written => class
     */
    private static function importsIn(string $text): array
    {
        if (preg_match('/^(function|const)\s/i', $text) === 1) {
            return [];
        }

        $imports = [];
        $prefix = '';

        if (preg_match('/^\\\\?([\w\\\\]+?)\\\\?\s*\{(.*)\}$/s', $text, $grouped) === 1) {
            $prefix = $grouped[1].'\\';
            $text = $grouped[2];
        }

        foreach (explode(',', $text) as $part) {
            $part = trim($part);

            if ($part === '' || preg_match('/^(function|const)\s/i', $part) === 1) {
                continue;
            }

            $words = preg_split('/\s+as\s+/i', $part) ?: [$part];
            $class = $prefix.ltrim(trim($words[0]), '\\');

            $imports[isset($words[1]) ? trim($words[1]) : self::shortName($class)] = $class;
        }

        return $imports;
    }

    /**
     * What stands on its line before the byte at $offset.
     */
    private function lineBefore(int $offset): string
    {
        $lineEnd = strrpos(substr($this->code, 0, $offset), "\n");
        $from = $lineEnd === false ? 0 : $lineEnd + 1;

        return substr($this->code, $from, $offset - $from);
    }

    /**
     * The blanks and tabs the line of the byte at $offset starts with.
     */
    private function indentOfLine(int $offset): string
    {
        preg_match('/^[ \t]*/', $this->lineBefore($offset), $lead);

        return $lead[0] ?? '';
    }

    /**
     * One level of indentation where nothing nearer says: a tab in a file
     * that starts lines with tabs, else four blanks.
     */
    private function unit(): string
    {
        return str_contains($this->code, "\n\t") ? "\t" : '    ';
    }

    /**
     * The byte after the token at $index.
     */
    private function endOf(int $index): int
    {
        return $this->tokens[$index]->pos + strlen($this->tokens[$index]->text);
    }

    /**
     * @param  MethodMap  $span
     */
    private function spanText(array $span): string
    {
        $from = $this->tokens[$span['start']]->pos;

        return substr($this->code, $from, $this->endOf($span['end']) - $from);
    }

    /**
     * What a member of the class starts its line with, and one level of
     * indentation inside it. The first thing in the body says the first,
     * where it starts its line; an empty body is one level in from the
     * class line. One level is a tab where a member starts with one, else
     * what a member is indented by beyond the class line.
     *
     * @param  ClassMap  $class
     *
     * @return array{member: string, unit: string}
     */
    private function indentOf(array $class): array
    {
        $classLead = $this->indentOfLine($this->tokens[$class['keyword']]->pos);
        $member = null;

        for ($i = $class['open'] + 1; $i < $class['close']; $i++) {
            $token = $this->tokens[$i];

            if ($token->is(T_WHITESPACE)) {
                continue;
            }

            $lead = $this->lineBefore($token->pos);

            if ($lead !== '' && trim($lead, " \t") === '') {
                $member = $lead;
            }

            break;
        }

        $member ??= $classLead.$this->unit();

        $unit = match (true) {
            str_contains($member, "\t") => "\t",
            $classLead !== $member && str_starts_with($member, $classLead) => substr($member, strlen($classLead)),
            default => '    ',
        };

        return ['member' => $member, 'unit' => $unit];
    }

    /**
     * What the class's closing brace starts its line with. Where the brace
     * shares its line with code, as in a class written on one line, it
     * goes to the indentation of the class line.
     *
     * @param  ClassMap  $class
     */
    private function closingLead(array $class): string
    {
        $lead = $this->lineBefore($this->tokens[$class['close']]->pos);

        return trim($lead, " \t") === '' ? $lead : $this->indentOfLine($this->tokens[$class['keyword']]->pos);
    }

    /**
     * A method written from column 0 with "\n" and four blanks a level, in
     * the file's indentation and line ends.
     */
    private function shape(string $method, string $member, string $unit): string
    {
        $lines = [];

        foreach (explode("\n", rtrim($method)) as $line) {
            preg_match('/^(?: {4})*/', $line, $lead);
            $levels = intdiv(strlen($lead[0] ?? ''), 4);
            $lines[] = $line === '' ? '' : $member.str_repeat($unit, $levels).substr($line, $levels * 4);
        }

        return implode($this->eol, $lines);
    }

    /**
     * The new methods of one class, in the place of the whitespace between
     * the last thing in its body and its closing brace. A comment that ends
     * the body stays, and the methods follow it.
     *
     * @param  ClassMap  $class
     * @param  list<string>  $methods
     *
     * @return Splice
     */
    private function methodsSplice(array $class, array $methods): array
    {
        $indent = $this->indentOf($class);
        $last = $class['close'] - 1;

        while ($last > $class['open'] && $this->tokens[$last]->is(T_WHITESPACE)) {
            $last--;
        }

        $from = $this->endOf($last);
        $text = '';

        foreach ($methods as $number => $method) {
            // One blank line between methods, and none before the first method of an empty body.
            $text .= ($number === 0 && $last === $class['open'] ? $this->eol : $this->eol.$this->eol).$this->shape($method, $indent['member'], $indent['unit']);
        }

        return [$from, $this->tokens[$class['close']]->pos - $from, $text.$this->eol.$this->closingLead($class)];
    }

    /**
     * One method in the place of another, indented as the one it replaces.
     *
     * @param  ClassMap  $class
     * @param  MethodMap  $span
     *
     * @return Splice
     */
    private function replacementSplice(array $class, array $span, string $method): array
    {
        $from = $this->tokens[$span['start']]->pos;
        $lead = $this->lineBefore($from);
        $indent = $this->indentOf($class);

        // The method's own line gives the indentation, where the method starts its line.
        $member = trim($lead, " \t") === '' ? $lead : $indent['member'];

        return [$from, $this->endOf($span['end']) - $from, ltrim($this->shape($method, $member, $indent['unit']), " \t")];
    }

    /**
     * The new imports of one namespace as one piece of text, and where it
     * goes. Null where the file has no place for an import.
     *
     * @param  list<string>  $imports  each as it stands between `use` and the semicolon
     *
     * @return Splice|null
     */
    private function importSplice(string $namespace, array $imports): ?array
    {
        $block = $this->namespaces[$namespace];
        $lines = array_map(static fn (string $import): string => 'use '.$import.';', $imports);

        if ($block['lastUse'] !== null) {
            $lead = $this->eol.$this->importLead($block['lastUse']);

            return [$this->endOf($block['lastUse']), 0, $lead.implode($lead, $lines)];
        }

        if ($block['statementEnd'] !== null) {
            return [$this->endOf($block['statementEnd']), 0, $this->eol.$this->eol.implode($this->eol, $lines)];
        }

        if ($block['bracketOpen'] !== null) {
            $lead = $this->eol.$this->unit();

            return [$this->endOf($block['bracketOpen']), 0, $lead.implode($lead, $lines).$this->eol];
        }

        // Code with no namespace line: after a declare line that leads the file, else after the opening tag.
        $openTag = null;
        $declareEnd = null;

        foreach ($this->tokens as $index => $token) {
            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_FUNCTION])) {
                break;
            }

            if ($token->is(T_OPEN_TAG)) {
                $openTag ??= $index;
            }

            if ($token->is(T_DECLARE)) {
                $end = $index;
                $count = count($this->tokens);

                while ($end < $count && $this->tokens[$end]->text !== ';') {
                    $end++;
                }

                $declareEnd = $end < $count ? $end : $declareEnd;
            }
        }

        if ($declareEnd !== null) {
            return [$this->endOf($declareEnd), 0, $this->eol.$this->eol.implode($this->eol, $lines)];
        }

        return $openTag === null ? null : [$this->endOf($openTag), 0, $this->eol.implode($this->eol, $lines).$this->eol];
    }

    /**
     * What the use statement that ends at $semicolon starts its line with,
     * so that a new import lines up with the ones a bracketed namespace
     * indents.
     */
    private function importLead(int $semicolon): string
    {
        $use = $semicolon;

        while ($use > 0 && ! $this->tokens[$use]->is(T_USE)) {
            $use--;
        }

        $lead = $this->lineBefore($this->tokens[$use]->pos);

        return trim($lead, " \t") === '' ? $lead : '';
    }

    /**
     * The type a method writes for its first parameter, null where the
     * parameter has none, and false where the method has no parameter.
     *
     * @param  MethodMap  $method
     */
    private function firstParameterType(array $method): string|false|null
    {
        $type = '';
        $depth = 0;
        $inAttribute = 0;

        for ($i = $method['fn']; $i < $method['end']; $i++) {
            $token = $this->tokens[$i];

            if ($token->isIgnorable()) {
                continue;
            }

            if ($depth === 0) {
                // Up to the bracket that opens the parameters.
                $depth = $token->text === '(' ? 1 : 0;

                continue;
            }

            if ($inAttribute > 0 || $token->is(T_ATTRIBUTE)) {
                $inAttribute += match (true) {
                    self::opensBrackets($token) => 1,
                    self::closesBrackets($token) => -1,
                    default => 0,
                };

                continue;
            }

            if ($token->is(T_VARIABLE)) {
                return $type === '' ? null : $type;
            }

            if ($token->text === ')' && $depth === 1) {
                return false;
            }

            if ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_ELLIPSIS, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG])) {
                continue;
            }

            $depth += match ($token->text) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            $type .= $token->text;
        }

        return false;
    }

    /**
     * The first parameter of a method as its variable is written, between
     * the function keyword and the brace that opens the body, or null where
     * the method has no parameter.
     */
    private function firstParameterName(int $from, int $open): ?string
    {
        for ($i = $from; $i < $open; $i++) {
            if ($this->tokens[$i]->is(T_VARIABLE)) {
                return $this->tokens[$i]->text;
            }
        }

        return null;
    }

    /**
     * The classes one parameter of a method is typed as, in full, in the
     * order written. What stands before the type is passed over: an
     * attribute, a visibility word of a promoted parameter.
     *
     * @param  MethodMap  $method
     *
     * @return list<string>
     */
    private function parameterClasses(string $namespace, array $method, int $position): array
    {
        $open = $method['fn'];

        while ($open < $method['end'] && $this->tokens[$open]->id !== ord('(')) {
            $open++;
        }

        if ($open >= $method['end']) {
            return [];
        }

        $classes = [];
        $attributeEnd = -1;

        foreach ($this->split($open, $this->closing($open))[$position] ?? [] as $index) {
            $token = $this->tokens[$index];

            if ($index <= $attributeEnd) {
                continue;
            }

            if ($token->is(T_ATTRIBUTE)) {
                $attributeEnd = $this->closing($index);

                continue;
            }

            // The type ends at the parameter's name: what follows is its default.
            if ($token->is(T_VARIABLE)) {
                break;
            }

            $class = $token->is(self::NAMES) ? $this->classFor($namespace, $token->text) : null;

            if ($class !== null) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * The class a static call is made on, from the two colons before the
     * method's name. Null where no class name stands there, or where the
     * name is a member of something else: what a member holds is not known.
     */
    private function calledClass(string $namespace, int $colons): ?string
    {
        $name = $this->previousCode($colons);

        if ($name === null || ! $this->tokens[$name]->is(self::NAMES)) {
            return null;
        }

        $before = $this->previousCode($name);

        if ($before !== null && $this->tokens[$before]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
            return null;
        }

        return $this->classFor($namespace, $this->tokens[$name]->text);
    }

    /**
     * The class an expression names, and how it is written: `Name::class`
     * as `short`, `qualified` or `full` with its leading backslash, and
     * `other` for a constant string and for a name relative to the
     * namespace. Null for anything else. After two colons the word is
     * compared by its text: the tokenizer gives it as a plain word.
     *
     * @param  list<int>  $indexes  the expression's code tokens
     *
     * @return array{class: string, style: string}|null
     */
    private function classNamed(string $namespace, array $indexes): ?array
    {
        if (count($indexes) === 1 && $this->tokens[$indexes[0]]->is(T_CONSTANT_ENCAPSED_STRING)) {
            return ['class' => ltrim(self::literal($this->tokens[$indexes[0]]->text), '\\'), 'style' => 'other'];
        }

        if (count($indexes) !== 3 || ! $this->tokens[$indexes[1]]->is(T_DOUBLE_COLON) || strcasecmp($this->tokens[$indexes[2]]->text, 'class') !== 0) {
            return null;
        }

        $name = $this->tokens[$indexes[0]];
        $class = $name->is(self::NAMES) ? $this->classFor($namespace, $name->text) : null;

        if ($class === null) {
            return null;
        }

        return ['class' => $class, 'style' => match (true) {
            $name->is(T_STRING) => 'short',
            $name->is(T_NAME_QUALIFIED) => 'qualified',
            $name->is(T_NAME_FULLY_QUALIFIED) => 'full',
            default => 'other',
        }];
    }

    /**
     * An entry of a list without its key: what follows the entry's first
     * arrow. The arrow of a short function is no key's, and such an entry
     * is left whole.
     *
     * @param  list<int>  $element  the entry's code tokens
     *
     * @return list<int>
     */
    private function valueOf(array $element): array
    {
        foreach ($element as $at => $index) {
            if ($this->tokens[$index]->is(T_FN)) {
                break;
            }

            if ($this->tokens[$index]->is(T_DOUBLE_ARROW)) {
                return array_slice($element, $at + 1);
            }
        }

        return $element;
    }

    /**
     * The namespace a token outside every pair of braces stands in: the one
     * the last namespace line before it names.
     */
    private function namespaceAt(int $index): string
    {
        $namespace = '';

        for ($i = 0; $i < $index; $i++) {
            if ($this->tokens[$i]->is(T_NAMESPACE)) {
                $name = $this->nextCode($i);
                $namespace = $name !== null && $this->tokens[$name]->is([T_STRING, T_NAME_QUALIFIED]) ? $this->tokens[$name]->text : '';
            }
        }

        return $namespace;
    }

    /**
     * Where the list the file returns stands: its return statement, its two
     * brackets, its entries as the positions of their code tokens, and the
     * namespace it stands in. Or the reason the file has no one list that
     * can be read.
     *
     * @return ListSpan|string
     */
    private function listSpan(): array|string
    {
        $returns = [];
        $depth = 0;
        $endsAfter = false;

        for ($i = 0, $count = count($this->tokens); $i < $count; $i++) {
            $token = $this->tokens[$i];

            if ($token->is(T_FUNCTION)) {
                // What a function returns is its own.
                $i = $this->memberEnd($i, $count) ?? $i;
            } elseif (self::opensBraces($token)) {
                $depth++;
            } elseif ($token->id === ord('}')) {
                $depth--;
            } elseif ($token->is(T_RETURN)) {
                $returns[] = [$i, $depth];
            } elseif ($token->is([T_ENDIF, T_ENDWHILE, T_ENDFOR, T_ENDFOREACH, T_ENDSWITCH, T_ENDDECLARE])) {
                // A block written with a colon has no brace to count: one that ends after the return may hold it.
                $endsAfter = $returns !== [];
            }
        }

        if ($returns === []) {
            return 'returns nothing';
        }

        if (count($returns) > 1) {
            return 'returns in more than one place';
        }

        [$return, $depth] = $returns[0];

        if ($depth !== 0 || $endsAfter) {
            return 'returns from inside a block';
        }

        $open = $this->nextCode($return);

        if ($open !== null && $this->tokens[$open]->is(T_ARRAY)) {
            $open = $this->nextCode($open);
        } elseif ($open !== null && $this->tokens[$open]->id !== ord('[')) {
            $open = null;
        }

        if ($open === null) {
            return 'does not return one plain list';
        }

        $close = $this->closing($open);
        $after = $this->nextCode($close);

        if ($after === null || $this->tokens[$after]->id !== ord(';')) {
            return 'does not return one plain list';
        }

        return ['return' => $return, 'open' => $open, 'close' => $close, 'elements' => $this->split($open, $close), 'namespace' => $this->namespaceAt($return)];
    }

    /**
     * The entries of a list that name a class, each with how it is written.
     *
     * @param  ListSpan  $list
     *
     * @return list<array{class: string, style: string}>
     */
    private function namedIn(array $list): array
    {
        $named = [];

        foreach ($list['elements'] as $element) {
            $entry = $this->classNamed($list['namespace'], $this->valueOf($element));

            if ($entry !== null) {
                $named[] = $entry;
            }
        }

        return $named;
    }

    /**
     * The name a new entry is written under, after the styles of the
     * entries that are there. Anything but the full name with a leading
     * backslash is written only where it cannot mean another class.
     *
     * @param  list<string>  $styles
     */
    private function nameInList(string $namespace, array $styles, string $class): string
    {
        $styles = array_values(array_unique($styles));
        $style = match (true) {
            $namespace !== '' => 'full',
            $styles === [] => 'qualified',
            count($styles) === 1 => $styles[0],
            default => 'full',
        };

        if ($style === 'qualified' && ! isset($this->namespaces['']['imports'][strtolower(explode('\\', $class)[0])])) {
            return $class;
        }

        if ($style === 'short') {
            $name = $this->nameFor('', $class);
            $short = self::shortName($class);

            if ($name === null && $this->namespaces['']['lastUse'] !== null && $this->isFree('', $short)) {
                $this->addImport('', $class);
                $name = $short;
            }

            if ($name !== null) {
                return $name;
            }
        }

        return '\\'.$class;
    }

    /**
     * The new entries of the returned list, and the comma the last entry
     * lacks. On lines of their own above the closing bracket where the
     * bracket starts its line; after the last thing in a list on one line;
     * else in the place of the whitespace before the bracket, which then
     * goes to a line of its own.
     *
     * @return list<Splice>
     */
    private function listSplices(): array
    {
        $list = $this->newEntries === [] ? null : $this->listSpan();

        if ($list === null || is_string($list)) {
            return [];
        }

        $entries = array_map(static fn (array $entry): string => $entry['name'].'::class', $this->newEntries);
        $closeAt = $this->tokens[$list['close']]->pos;
        $returnLead = $this->indentOfLine($this->tokens[$list['return']]->pos);
        $lastEntry = $list['elements'] === [] ? null : $list['elements'][count($list['elements']) - 1];
        $comma = null;
        $indent = $returnLead.$this->unit();

        if ($lastEntry !== null) {
            $lastToken = $lastEntry[count($lastEntry) - 1];
            $next = $this->nextCode($lastToken);
            $lead = $this->lineBefore($this->tokens[$lastEntry[0]]->pos);

            // The entries line up with the last one, where it starts its line.
            $indent = trim($lead, " \t") === '' ? $lead : $indent;
            $comma = $next !== null && $this->tokens[$next]->id === ord(',') ? null : $this->endOf($lastToken);
        }

        $bracketLead = $this->lineBefore($closeAt);

        if (trim($bracketLead, " \t") === '') {
            $lines = implode('', array_map(fn (string $entry): string => $indent.$entry.','.$this->eol, $entries));

            return [...($comma === null ? [] : [[$comma, 0, ',']]), [$closeAt - strlen($bracketLead), 0, $lines]];
        }

        $last = $list['close'] - 1;

        while ($last > $list['open'] && $this->tokens[$last]->is(T_WHITESPACE)) {
            $last--;
        }

        $from = $this->endOf($last);
        $openEnd = $this->endOf($list['open']);

        if ($lastEntry !== null && ! str_contains(substr($this->code, $openEnd, $closeAt - $openEnd), "\n")) {
            return [[$from, 0, $comma === null ? ' '.implode(', ', $entries).',' : ', '.implode(', ', $entries)]];
        }

        $lines = implode('', array_map(fn (string $entry): string => $this->eol.$indent.$entry.',', $entries)).$this->eol.$returnLead;

        if ($comma === $from) {
            return [[$from, $closeAt - $from, ','.$lines]];
        }

        return [...($comma === null ? [] : [[$comma, 0, ',']]), [$from, $closeAt - $from, $lines]];
    }

    /**
     * Whether a body returns anywhere in its own lines. What a function
     * inside it returns is that function's own.
     */
    private function returnsIn(int $open, int $close): bool
    {
        for ($i = $open + 1; $i < $close; $i++) {
            if ($this->tokens[$i]->is(T_FUNCTION)) {
                $i = $this->memberEnd($i, $close) ?? $i;
            } elseif ($this->tokens[$i]->is(T_RETURN)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the first thing in a body starts its line with: the body's
     * indentation. Null for an empty body, and for one that starts on the
     * line of its opening brace.
     */
    private function bodyLead(int $open, int $close): ?string
    {
        for ($i = $open + 1; $i < $close; $i++) {
            if ($this->tokens[$i]->is(T_WHITESPACE)) {
                continue;
            }

            $lead = $this->lineBefore($this->tokens[$i]->pos);

            return trim($lead, " \t") === '' ? $lead : null;
        }

        return null;
    }

    /**
     * A method made for statements: public, returning void, written from
     * column 0 with "\n" and four blanks a level, as addMethods() takes it.
     *
     * @param  list<string>  $statements
     */
    private static function madeMethod(string $name, array $statements): string
    {
        $lines = [];

        foreach ($statements as $statement) {
            foreach (explode("\n", rtrim($statement)) as $line) {
                $lines[] = $line === '' ? '' : '    '.$line;
            }
        }

        return 'public function '.$name."(): void\n{\n".implode("\n", $lines)."\n}";
    }

    /**
     * The new statements of one method. On lines of their own above the
     * closing brace where the brace starts its line, so that nothing the
     * body holds is touched; else in the place of the whitespace before the
     * brace, which then goes to a line of its own.
     *
     * @param  ClassMap  $class
     * @param  MethodMap  $span
     * @param  list<string>  $statements
     *
     * @return Splice
     */
    private function statementsSplice(array $class, array $span, array $statements): array
    {
        $open = $this->bodyOpen($span['fn']);
        $close = $span['end'];
        $closeAt = $this->tokens[$close]->pos;
        $unit = $this->indentOf($class)['unit'];
        $methodLead = $this->indentOfLine($this->tokens[$span['start']]->pos);
        $indent = $this->bodyLead($open, $close) ?? $methodLead.$unit;
        $text = implode($this->eol, array_map(fn (string $statement): string => $this->shape($statement, $indent, $unit), $statements));
        $braceLead = $this->lineBefore($closeAt);

        if (trim($braceLead, " \t") === '') {
            return [$closeAt - strlen($braceLead), 0, $text.$this->eol];
        }

        $last = $close - 1;

        while ($last > $open && $this->tokens[$last]->is(T_WHITESPACE)) {
            $last--;
        }

        $from = $this->endOf($last);

        return [$from, $closeAt - $from, $this->eol.$text.$this->eol.$methodLead];
    }
}
