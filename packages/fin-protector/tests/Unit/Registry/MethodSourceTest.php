<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Registry\MethodSource;

/**
 * A method's own tokens, one blank between two. The code is written to a
 * file by the test, so the formatter never sees it and each line stays as
 * it is here. The class to read is Written. $afterwards is what the file
 * holds once the class is loaded: the same, other code, or null for no file.
 */
function finProtectorMethodText(string $code, string $method, string|false|null $afterwards = false): string
{
    $namespace = 'Written'.bin2hex(random_bytes(4));
    $bare = (string) tempnam(sys_get_temp_dir(), 'method');
    $file = $bare.'.php';

    try {
        file_put_contents($file, "<?php\n\nnamespace {$namespace};\n\n{$code}\n");

        // PHP 8.2 calls "${name}" deprecated. How it is read is the question here.
        set_error_handler(static fn (): bool => true, E_DEPRECATED);

        try {
            require $file;
        } finally {
            restore_error_handler();
        }

        if ($afterwards === null) {
            unlink($file);
        } elseif ($afterwards !== false) {
            file_put_contents($file, $afterwards);
        }

        $tokens = MethodSource::of(new ReflectionMethod($namespace.'\\Written', $method));
    } finally {
        foreach ([$file, $bare] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    return implode(' ', array_map(static fn (PhpToken $token): string => $token->text, $tokens));
}

it('gives a method from its function keyword to the brace that closes it', function (string $code, string $method, string $text): void {
    expect(finProtectorMethodText($code, $method))->toBe($text);
})->with([
    'written in the class' => ["class Written {\n    public static function canView(): bool\n    {\n        return true;\n    }\n}", 'canView', 'function canView ( ) : bool { return true ; }'],
    'written in a parent' => ["class Base {\n    public function rule() { return 1; }\n}\nclass Written extends Base {\n}", 'rule', 'function rule ( ) { return 1 ; }'],
    'written in a trait' => ["trait Shared {\n    public function rule() { return 1; }\n}\nclass Written {\n    use Shared;\n}", 'rule', 'function rule ( ) { return 1 ; }'],
    'with comments in and around it' => ["class Written {\n    /** 'above' */\n    public function rule() // 'beside'\n    {\n        # 'within'\n        return /* 'before' */ 1;\n        // 'below'\n    }\n}", 'rule', 'function rule ( ) { return 1 ; }'],
    'with an attribute above it and one on its line' => ["class Written {\n    #[Note('above')]\n    #[Note('beside')] public function rule() { return 1; }\n}", 'rule', 'function rule ( ) { return 1 ; }'],
    'with more on its last line' => ["class Written {\n    public function rule()\n    {\n        return 1;\n    } const NAME = 'name'; public function other() { return 2; }\n}", 'rule', 'function rule ( ) { return 1 ; }'],
    'with a block and an array of its own' => ["class Written {\n    public function rule() { if (true) { return [1]; } return match (true) { default => 2 }; } const NAME = 'name';\n}", 'rule', 'function rule ( ) { if ( true ) { return [ 1 ] ; } return match ( true ) { default => 2 } ; }'],
    'with a name in braces inside a text' => ["class Written {\n    public function rule(\$name) { return \"a {\$name} b\"; } const NAME = 'name';\n}", 'rule', 'function rule ( $name ) { return " a  { $name }  b " ; }'],
    'with the older way to write one' => ["class Written {\n    public function rule(\$name) { return \"a \${name} b\"; } const NAME = 'name';\n}", 'rule', 'function rule ( $name ) { return " a  ${ name }  b " ; }'],
    'with a brace that is part of a text' => ["class Written {\n    public function rule(\$name) { return [\"{\$name}}\", \"{\$name}{\", 'two']; } const NAME = 'name';\n}", 'rule', 'function rule ( $name ) { return [ " { $name } } " , " { $name } { " , \'two\' ] ; }'],
    'the first of two on a line' => ["class Written {\n    public function view() { return 'one'; } public function viewAny() { return 'two'; }\n}", 'view', "function view ( ) { return 'one' ; }"],
    'the second of two on a line' => ["class Written {\n    public function view() { return 'one'; } public function viewAny() { return 'two'; }\n}", 'viewAny', "function viewAny ( ) { return 'two' ; }"],
    'the second of two on a line, with a function of the first\'s own' => ["class Written {\n    public function view() { return fn () => function () { return 'one'; }; } public function rule() { return 'two'; }\n}", 'rule', "function rule ( ) { return 'two' ; }"],
    'that gives its answer by reference' => ["class Written {\n    public function other() {} public function &rule() { static \$rows = []; return \$rows; }\n}", 'rule', 'function & rule ( ) { static $rows = [ ] ; return $rows ; }'],
    'named with a word PHP keeps for itself' => ["class Written {\n    public function other() {} public function list() { return 1; }\n}", 'list', 'function list ( ) { return 1 ; }'],
    'handed on by a trait under another name' => ["trait Shared {\n    public function rule() { return 1; }\n}\nclass Written {\n    use Shared { rule as asked; }\n    public function rule() { return 2; }\n}", 'asked', 'function rule ( ) { return 1 ; }'],
]);

it('gives nothing where there is no body to read, and throws nothing', function (string $code, string $method, string|false|null $afterwards = false): void {
    expect(finProtectorMethodText($code, $method, $afterwards))->toBe('');
})->with([
    'an abstract method' => ["abstract class Written {\n    abstract public function rule(): bool; public function other() { return 'other'; }\n}", 'rule'],
    'a method an interface asks for' => ["interface Written {\n    public function rule(): bool;\n}", 'rule'],
    'a method of PHP itself' => ['class Written extends \\ArrayObject {}', 'count'],
    'a file that is gone' => ["class Written {\n    public function rule() { return 1; }\n}", 'rule', null],
    'a file that is shorter now' => ["class Written {\n    public function rule() { return 1; }\n}", 'rule', "<?php\n"],
    'a file that ends inside the method now' => ["class Written {\n    public function rule()\n    {\n        return 1;\n    }\n}", 'rule', "<?php\n\nnamespace Cut;\n\nclass Written {\n    public function rule()\n    {\n        return 1;\n"],
]);

it('reads a text as it stands between its quotes', function (string $literal, string $text): void {
    $token = PhpToken::tokenize('<?php '.$literal.';')[1];

    expect($token->is(T_CONSTANT_ENCAPSED_STRING))->toBeTrue()
        ->and(MethodSource::literal($token))->toBe($text);
})->with([
    'in single quotes' => ["'thing.view'", 'thing.view'],
    'in double quotes' => ['"thing.view"', 'thing.view'],
    'an empty one' => ["''", ''],
    'a quote in it' => ["'it\\'s.mine'", "it's.mine"],
    'a backslash written twice' => ["'App\\\\Models'", 'App\\Models'],
    'a backslash written once, which is dropped' => ["'App\\Models'", 'AppModels'],
]);
