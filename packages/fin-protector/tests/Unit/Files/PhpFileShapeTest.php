<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Files\PhpFile;

/**
 * The shape of a policy's method, told from its tokens: one check of one
 * key, an answer of yes to everyone, or anything else. A command that finds
 * a method which does not name its key asks this to say what the method does
 * instead.
 *
 * A shape is compared by its value. No class is loaded: the class every case
 * writes exists nowhere, and each case holds that it still does not after
 * the question.
 */

/**
 * What shapeOf() says of the method a class body holds under the name, with
 * the shape as its value. Null where the class has no such method.
 *
 * @return array{shape: string, checks: string|null}|null
 */
function finProtectorShapeIn(string $body, string $name, string $lead = 'class'): ?array
{
    $class = 'Nowhere\\Policies\\PagePolicy';
    $file = PhpFile::read("<?php\n\nnamespace Nowhere\\Policies;\n\n{$lead} PagePolicy\n{\n{$body}\n}\n");

    expect($file)->toBeInstanceOf(PhpFile::class);

    $map = $file->find($class);

    expect($map)->toBeArray();

    $shape = $file->shapeOf($map, $name);

    expect(class_exists($class, false))->toBeFalse('the class was loaded');

    return $shape === null ? null : ['shape' => $shape['shape']->value, 'checks' => $shape['checks']];
}

it('tells the shape of a method from its body', function (string $name, string $method, string $shape, ?string $checks): void {
    expect(finProtectorShapeIn($method, $name))->toBe(['shape' => $shape, 'checks' => $checks]);
})->with([
    'the generated method, naming its key' => [
        'viewAny',
        "    public function viewAny(AuthUser \$authUser): bool\n    {\n        return \$authUser->can('page.viewAny');\n    }",
        'one-check',
        'page.viewAny',
    ],
    'the generated method with an older key' => [
        'view',
        "    public function view(AuthUser \$authUser, Page \$page): bool\n    {\n        return \$authUser->can('view_page');\n    }",
        'one-check',
        'view_page',
    ],
    'another parameter name, no types and double quotes' => [
        'create',
        "    public function create(\$user)\n    {\n        return \$user->can(\"create_page\");\n    }",
        'one-check',
        'create_page',
    ],
    'a check and a condition' => [
        'update',
        "    public function update(User \$user, Page \$page): bool\n    {\n        return \$user->can('update_page') && \$page->exists;\n    }",
        'other',
        null,
    ],
    'another method of the user' => [
        'delete',
        "    public function delete(User \$user, Page \$page): bool\n    {\n        return \$user->hasPermissionTo('delete_page');\n    }",
        'other',
        null,
    ],
    'the key in a constant' => [
        'restore',
        "    public function restore(User \$user, Page \$page): bool\n    {\n        return \$user->can(self::RESTORE);\n    }",
        'other',
        null,
    ],
    'an if with two returns' => [
        'reorder',
        "    public function reorder(User \$user): bool\n    {\n        if (! \$user->can('reorder_page')) {\n            return false;\n        }\n\n        return true;\n    }",
        'other',
        null,
    ],
    'the user of the request' => [
        'deleteAny',
        "    public function deleteAny(User \$user): bool\n    {\n        return auth()->user()->can('delete_any_page');\n    }",
        'other',
        null,
    ],
    'no to everyone' => [
        'restoreAny',
        "    public function restoreAny(User \$user): bool\n    {\n        return false;\n    }",
        'other',
        null,
    ],
    'yes to everyone' => [
        'forceDelete',
        "    public function forceDelete(User \$user, Page \$page): bool\n    {\n        return true;\n    }",
        'yes',
        null,
    ],
    'the generated method with a comment and a docblock in its body' => [
        'replicate',
        "    public function replicate(AuthUser \$authUser, Page \$page): bool\n    {\n        // kept from the old app\n        /** @var AuthUser \$authUser */\n        return \$authUser->can('page.replicate');\n    }",
        'one-check',
        'page.replicate',
    ],
]);

it('tells the shape of a method at the edges of each rule', function (string $signature, string $body, string $shape, ?string $checks): void {
    expect(finProtectorShapeIn("    public function view({$signature})\n    {\n{$body}\n    }", 'view'))->toBe(['shape' => $shape, 'checks' => $checks]);
})->with([
    'a check on a variable that is not the first parameter' => ['User $user, Page $page', "        return \$page->can('x');", 'other', null],
    'a check on a variable that is no parameter' => ['User $user', "        return \$other->can('x');", 'other', null],
    'a second argument' => ['User $user, Page $page', "        return \$user->can('x', \$page);", 'other', null],
    'a named argument' => ['User $user', "        return \$user->can(abilities: 'x');", 'other', null],
    'a call that passes over null' => ['?User $user', "        return \$user?->can('x');", 'other', null],
    'a string with a variable in it' => ['User $user, string $name', '        return $user->can("x.{$name}");', 'other', null],
    'a heredoc' => ['User $user', "        return \$user->can(<<<'KEY'\n            x\n            KEY);", 'other', null],
    'a string with an escaped single quote' => ['User $user', "        return \$user->can('the owner\\'s page');", 'one-check', "the owner's page"],
    'a string with an escaped double quote' => ['User $user', '        return $user->can("the \"page\"");', 'one-check', 'the "page"'],
    'the method name in capitals' => ['User $user', "        return \$user->CAN('x');", 'one-check', 'x'],
    'an array of keys' => ['User $user', "        return \$user->can(['x']);", 'other', null],
    'a check turned around' => ['User $user', "        return ! \$user->can('x');", 'other', null],
    'a first parameter taken by reference' => ['User &$user', "        return \$user->can('x');", 'one-check', 'x'],
    'TRUE in capitals' => ['User $user', '        return TRUE;', 'yes', null],
    'true in brackets' => ['User $user', '        return (true);', 'other', null],
    'true under another name' => ['User $user', '        return 1;', 'other', null],
    'two statements that end in a check' => ['User $user', "        \$user->refresh();\n\n        return \$user->can('x');", 'other', null],
    'two statements that end in true' => ['User $user', "        report('asked');\n\n        return true;", 'other', null],
    'a statement after the return' => ['User $user', "        return true;\n\n        return false;", 'other', null],
    'a return with no value' => ['User $user', '        return;', 'other', null],
    'an empty body' => ['User $user', '', 'other', null],
    'a body of comments alone' => ['User $user', "        // return true;\n        // return \$user->can('x');", 'other', null],
    'no parameter, and yes' => ['', '        return true;', 'yes', null],
    'no parameter, and a check' => ['', "        return \$user->can('x');", 'other', null],
    'blanks and comments between all the tokens of a check' => [
        "\n        /* who */ User \$user, // asks\n    ",
        "\n\n        # before\n        return /* a */ \$user // b\n            -> /** c */ can\n            ( /* d */ 'x' /* e */ )\n            /* f */ ;\n        // after\n",
        'one-check',
        'x',
    ],
    'blanks and comments between the tokens of true' => ['User $user', "        /* a */ return // b\n            true /* c */ ; # d", 'yes', null],
]);

it('gives null for a method the class does not have, and finds one under a name in another case', function (): void {
    $body = "    public function viewAny(User \$user): bool\n    {\n        return \$user->can('x');\n    }";

    expect(finProtectorShapeIn($body, 'view'))->toBeNull()
        ->and(finProtectorShapeIn($body, 'VIEWANY'))->toBe(['shape' => 'one-check', 'checks' => 'x']);
});

it('takes a method with no body for anything else, and reads the method after it', function (): void {
    $body = "    abstract public function view(User \$user): bool;\n\n    public function update(User \$user): bool\n    {\n        return true;\n    }";

    expect(finProtectorShapeIn($body, 'view', 'abstract class'))->toBe(['shape' => 'other', 'checks' => null])
        ->and(finProtectorShapeIn($body, 'update', 'abstract class'))->toBe(['shape' => 'yes', 'checks' => null]);
});
