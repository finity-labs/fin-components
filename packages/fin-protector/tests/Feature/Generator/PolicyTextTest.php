<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Files\PhpFile;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Registry\LabelResolver;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User as BaseUser;

/**
 * The text of a policy the generator writes: a method's text and a new
 * file's text, byte for byte. Whether Laravel and Filament can call it is
 * GeneratedPolicyCallsTest's.
 *
 * Every method names the acting user $authUser. Its type is Laravel's base
 * user class, imported as AuthUser, or the contract where the planner asks
 * for it. The record keeps the model's own name, so a user model's record
 * is $user.
 */

/**
 * The file the design's sample shows for App\Models\Blog\Post, with two of
 * its abilities.
 */
function finProtectorSamplePolicy(): string
{
    return <<<'PHP'
    <?php

    namespace App\Policies\Blog;

    use App\Models\Blog\Post;
    use Illuminate\Foundation\Auth\User as AuthUser;

    class PostPolicy
    {
        public function viewAny(AuthUser $authUser): bool
        {
            return $authUser->can('blog.post.viewAny');
        }

        public function update(AuthUser $authUser, Post $post): bool
        {
            return $authUser->can('blog.post.update');
        }
    }

    PHP;
}

/**
 * The first line of each method of a text, by method name.
 *
 * @return array<string, string>
 */
function finProtectorSignatures(string $text): array
{
    preg_match_all('/^ *(public function (\w+)\(.*)$/m', $text, $found);

    return array_combine($found[2], $found[1]);
}

it('writes the sample file byte for byte: LF, four blanks, a final newline, the imports in order, the methods as given', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\Blog\\PostPolicy', 'App\\Models\\Blog\\Post', BaseUser::class, [
        'viewAny' => 'blog.post.viewAny',
        'update' => 'blog.post.update',
    ]);

    expect($text)->toBe(finProtectorSamplePolicy())
        ->and($text)->toStartWith("<?php\n\nnamespace App\\Policies\\Blog;\n\nuse App\\Models\\Blog\\Post;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass PostPolicy\n{\n    public function viewAny(AuthUser \$authUser): bool\n    {\n        return \$authUser->can('blog.post.viewAny');\n    }\n\n    public function update(AuthUser \$authUser, Post \$post): bool\n")
        ->and($text)->toEndWith("        return \$authUser->can('blog.post.update');\n    }\n}\n")
        // The acting user is $authUser and nothing else: no method of the file writes $user.
        ->and($text)->not->toContain('$user')
        ->and($text)->not->toContain("\r")
        ->and($text)->not->toContain("\t");
});

it('keeps the methods in the order the keys are given, with one empty line between two', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\Blog\\PostPolicy', 'App\\Models\\Blog\\Post', BaseUser::class, [
        'update' => 'blog.post.update',
        'publish' => 'blog.post.publish',
        'viewAny' => 'blog.post.viewAny',
    ]);

    expect(array_keys(finProtectorSignatures($text)))->toBe(['update', 'publish', 'viewAny'])
        ->and(substr_count($text, "    }\n\n    public function "))->toBe(2)
        ->and($text)->not->toContain("\n\n\n")
        ->and($text)->not->toContain("{\n\n")
        ->and($text)->not->toContain("\n\n}");
});

it('writes a plain class: no strict types line, no final, no parent, no trait, no docblock, no comment', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\Blog\\PostPolicy', 'App\\Models\\Blog\\Post', BaseUser::class, [
        'viewAny' => 'blog.post.viewAny',
        'update' => 'blog.post.update',
        'publish' => 'blog.post.publish',
    ]);

    $body = substr($text, (int) strpos($text, "class PostPolicy\n"));

    expect($text)->not->toContain('declare(')
        ->and($text)->not->toContain('final')
        ->and($text)->not->toContain('extends')
        ->and($text)->not->toContain('implements')
        ->and($text)->not->toContain('/**')
        ->and($text)->not->toContain('//')
        ->and($text)->not->toContain('#')
        ->and($body)->not->toContain('use ')
        ->and($text)->toContain("\nclass PostPolicy\n{\n    public function viewAny(");
});

it('gives each of Filament\'s twelve abilities the parameters Filament asks it with', function (string $ability): void {
    // Written out here from Filament's resource helpers, and not read from the class under test.
    $askedWithTheClass = ['viewAny', 'create', 'deleteAny', 'forceDeleteAny', 'restoreAny', 'reorder'];
    $askedWithARecord = ['view', 'update', 'delete', 'forceDelete', 'restore', 'replicate'];

    expect([...$askedWithTheClass, ...$askedWithARecord])->toEqualCanonicalizing(array_keys(LabelResolver::ABILITIES));

    $parameters = in_array($ability, $askedWithTheClass, true) ? 'AuthUser $authUser' : 'AuthUser $authUser, Post $post';

    expect((new PolicyText)->method($ability, "blog.post.{$ability}", 'AuthUser', 'Post', 'post'))
        ->toBe("public function {$ability}({$parameters}): bool\n{\n    return \$authUser->can('blog.post.{$ability}');\n}");
})->with(array_keys(LabelResolver::ABILITIES));

it('gives any other ability an optional record', function (string $ability, string $method): void {
    expect((new PolicyText)->method($ability, 'blog.post.'.$ability, 'AuthUser', 'Post', 'post'))
        ->toBe("public function {$method}(AuthUser \$authUser, ?Post \$post = null): bool\n{\n    return \$authUser->can('blog.post.{$ability}');\n}");
})->with([
    'an added ability' => ['publish', 'publish'],
    'an added ability with a dash' => ['mark-paid', 'markPaid'],
    'one of the twelve in another case' => ['ViewAny', 'ViewAny'],
    'one of the six asked with the class, written with a dash' => ['view-any', 'viewAny'],
    'one of the six asked with a record, written with a dash, which the Gate can still ask with the class' => ['force-delete', 'forceDelete'],
    'a relation manager\'s ability' => ['attachAny', 'attachAny'],
]);

it('writes a method from column 0 with LF and four blanks, and no line end after its closing brace', function (): void {
    $method = (new PolicyText)->method('update', 'blog.post.update', 'AuthUser', 'Post', 'post');

    expect($method)->toBe("public function update(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can('blog.post.update');\n}")
        ->and($method)->toStartWith('public function ')
        ->and($method)->toEndWith("\n}")
        ->and($method)->not->toContain("\r");
});

it('writes the user\'s and the model\'s type as they are given, and names the acting user $authUser whatever its type', function (): void {
    $text = new PolicyText;

    expect($text->method('update', 'k', 'AuthUser', '\\Acme\\Crm\\Models\\User', 'model'))
        ->toStartWith('public function update(AuthUser $authUser, \\Acme\\Crm\\Models\\User $model): bool')
        ->and($text->method('publish', 'k', '\\Illuminate\\Foundation\\Auth\\User', 'Models\\Post', 'entry'))
        ->toStartWith('public function publish(\\Illuminate\\Foundation\\Auth\\User $authUser, ?Models\\Post $entry = null): bool')
        ->and($text->method('viewAny', 'k', 'Authorizable', 'Post', 'post'))
        ->toBe("public function viewAny(Authorizable \$authUser): bool\n{\n    return \$authUser->can('k');\n}")
        ->and($text->method('viewAny', 'k', 'User', 'Post', 'post'))
        ->toBe("public function viewAny(User \$authUser): bool\n{\n    return \$authUser->can('k');\n}");
});

it('asks the acting user for the key, and never the record, where the record is a user too', function (): void {
    $text = new PolicyText;

    expect($text->method('view', 'user.view', 'AuthUser', 'User', 'user'))
        ->toBe("public function view(AuthUser \$authUser, User \$user): bool\n{\n    return \$authUser->can('user.view');\n}")
        ->and($text->method('impersonate', 'user.impersonate', 'AuthUser', 'User', 'user'))
        ->toBe("public function impersonate(AuthUser \$authUser, ?User \$user = null): bool\n{\n    return \$authUser->can('user.impersonate');\n}");
});

it('names the record after the model\'s short name in camel case, $user for a user model, and $model where that name is the acting user\'s, PHP\'s own or none', function (string $model, string $variable): void {
    expect((new PolicyText)->recordVariable($model))->toBe($variable);
})->with([
    'a model in a subfolder' => ['App\\Models\\Blog\\Post', 'post'],
    'a name of two words' => ['App\\Models\\OrderItem', 'orderItem'],
    'the user model' => ['App\\Models\\User', 'user'],
    'a user model of another namespace' => ['Acme\\Crm\\Models\\User', 'user'],
    'the base user class itself' => ['Illuminate\\Foundation\\Auth\\User', 'user'],
    'a model called AuthUser, whose name the acting user has' => ['App\\Models\\AuthUser', 'model'],
    'a model whose name gives authUser in camel case' => ['App\\Models\\Auth_User', 'model'],
    'a model called Authuser, which is another variable to PHP' => ['App\\Models\\Authuser', 'authuser'],
    'a model called This, whose name PHP keeps for itself' => ['App\\Models\\This', 'model'],
    'a model with no namespace' => ['Invoice', 'invoice'],
    'a name with an underscore' => ['App\\Models\\Order_Item', 'orderItem'],
    'a name that leaves nothing in camel case' => ['App\\Models\\_', 'model'],
]);

it('reads view(AuthUser $authUser, User $user) in the user model\'s own policy, with the model and the base user class both imported', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\UserPolicy', 'App\\Models\\User', BaseUser::class, [
        'viewAny' => 'user.viewAny',
        'view' => 'user.view',
        'update' => 'user.update',
        'impersonate' => 'user.impersonate',
    ]);

    expect(finProtectorSignatures($text))->toBe([
        'viewAny' => 'public function viewAny(AuthUser $authUser): bool',
        'view' => 'public function view(AuthUser $authUser, User $user): bool',
        'update' => 'public function update(AuthUser $authUser, User $user): bool',
        'impersonate' => 'public function impersonate(AuthUser $authUser, ?User $user = null): bool',
    ])
        ->and($text)->toStartWith("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\User;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass UserPolicy\n{\n")
        ->and(substr_count($text, "\nuse "))->toBe(2)
        // The key is asked of the acting user in every method, and of the record in none.
        ->and(substr_count($text, 'return $authUser->can('))->toBe(4)
        ->and($text)->not->toContain('$user->can(')
        ->and(finProtectorLint($text))->toBe('ok');
});

it('writes the model under the alias too where the model is the base user class itself, with one import', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\UserPolicy', BaseUser::class, '\\'.BaseUser::class, ['viewAny' => 'user.viewAny', 'update' => 'user.update']);

    expect(finProtectorSignatures($text))->toBe([
        'viewAny' => 'public function viewAny(AuthUser $authUser): bool',
        'update' => 'public function update(AuthUser $authUser, AuthUser $user): bool',
    ])
        ->and($text)->toStartWith("<?php\n\nnamespace App\\Policies;\n\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass UserPolicy\n{\n")
        ->and(substr_count($text, "\nuse "))->toBe(1)
        ->and(finProtectorLint($text))->toBe('ok');
});

it('imports the acting user\'s type and writes the model in full where the model\'s short name is the name that type is written with', function (string $policy, string $model, string $user, string $import, array $signatures): void {
    $text = (new PolicyText)->newFile($policy, $model, $user, [
        'viewAny' => 'k.viewAny',
        'update' => 'k.update',
        'merge' => 'k.merge',
    ]);

    expect(finProtectorSignatures($text))->toBe($signatures)
        ->and($text)->toContain(";\n\nuse {$import};\n\nclass ")
        ->and(substr_count($text, "\nuse "))->toBe(1)
        ->and(finProtectorLint($text))->toBe('ok');
})->with([
    'a model called AuthUser, under the base user class' => [
        'App\\Policies\\AuthUserPolicy',
        'App\\Models\\AuthUser',
        BaseUser::class,
        'Illuminate\\Foundation\\Auth\\User as AuthUser',
        [
            'viewAny' => 'public function viewAny(AuthUser $authUser): bool',
            'update' => 'public function update(AuthUser $authUser, \\App\\Models\\AuthUser $model): bool',
            'merge' => 'public function merge(AuthUser $authUser, ?\\App\\Models\\AuthUser $model = null): bool',
        ],
    ],
    'a model called Authorizable, under the contract' => [
        'App\\Policies\\AuthorizablePolicy',
        'App\\Models\\Authorizable',
        Authorizable::class,
        'Illuminate\\Contracts\\Auth\\Access\\Authorizable',
        [
            'viewAny' => 'public function viewAny(Authorizable $authUser): bool',
            'update' => 'public function update(Authorizable $authUser, \\App\\Models\\Authorizable $authorizable): bool',
            'merge' => 'public function merge(Authorizable $authUser, ?\\App\\Models\\Authorizable $authorizable = null): bool',
        ],
    ],
    'a package\'s model that shares the short name of a user class of the app' => [
        'App\\Policies\\Vendor\\Crm\\UserPolicy',
        'Acme\\Crm\\Models\\User',
        'App\\Models\\User',
        'App\\Models\\User',
        [
            'viewAny' => 'public function viewAny(User $authUser): bool',
            'update' => 'public function update(User $authUser, \\Acme\\Crm\\Models\\User $user): bool',
            'merge' => 'public function merge(User $authUser, ?\\Acme\\Crm\\Models\\User $user = null): bool',
        ],
    ],
]);

it('writes a package\'s user model under its own short name beside the base user class, which has the alias', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\Vendor\\Crm\\UserPolicy', 'Acme\\Crm\\Models\\User', BaseUser::class, ['update' => 'crm.user.update']);

    expect(finProtectorSignatures($text)['update'])->toBe('public function update(AuthUser $authUser, User $user): bool')
        ->and($text)->toStartWith("<?php\n\nnamespace App\\Policies\\Vendor\\Crm;\n\nuse Acme\\Crm\\Models\\User;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass UserPolicy\n{\n")
        ->and(finProtectorLint($text))->toBe('ok');
});

it('takes two short names that differ only in case for one name', function (string $policy, string $model, string $user, string $signature): void {
    $text = (new PolicyText)->newFile($policy, $model, $user, ['update' => 'member.update']);

    expect(finProtectorSignatures($text)['update'])->toBe($signature)
        ->and(substr_count($text, "\nuse "))->toBe(1)
        ->and(finProtectorLint($text))->toBe('ok');
})->with([
    'a model and a user class of the app' => ['App\\Policies\\MemberPolicy', 'Acme\\Crm\\Models\\member', 'App\\Models\\Member', 'public function update(Member $authUser, \\Acme\\Crm\\Models\\member $member): bool'],
    'a model called authuser and the alias of the base user class' => ['App\\Policies\\AuthuserPolicy', 'App\\Models\\authuser', BaseUser::class, 'public function update(AuthUser $authUser, \\App\\Models\\authuser $authuser): bool'],
]);

it('writes a class in full where its short name is the policy\'s own', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\GatePolicy', 'App\\Models\\Gate', 'Acme\\Auth\\GatePolicy', ['update' => 'gate.update']);

    expect(finProtectorSignatures($text)['update'])->toBe('public function update(\\Acme\\Auth\\GatePolicy $authUser, Gate $gate): bool')
        ->and($text)->toContain("\n\nuse App\\Models\\Gate;\n\nclass GatePolicy\n")
        ->and(substr_count($text, "\nuse "))->toBe(1)
        ->and(finProtectorLint($text))->toBe('ok');
});

it('writes the base user class in full where the policy itself is called AuthUser', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\AuthUser', 'App\\Models\\Gate', BaseUser::class, ['update' => 'gate.update']);

    expect(finProtectorSignatures($text)['update'])->toBe('public function update(\\Illuminate\\Foundation\\Auth\\User $authUser, Gate $gate): bool')
        ->and($text)->toContain("\n\nuse App\\Models\\Gate;\n\nclass AuthUser\n")
        ->and(substr_count($text, "\nuse "))->toBe(1)
        ->and(finProtectorLint($text))->toBe('ok');
});

it('sorts the imports as a formatter does: without regard to case, a namespace before a longer name', function (array $classes, array $imports): void {
    [$model, $user] = $classes;

    $text = (new PolicyText)->newFile('App\\Policies\\PostPolicy', $model, $user, ['update' => 'post.update']);

    preg_match_all('/^use (.+);$/m', $text, $found);

    expect($found[1])->toBe($imports)
        ->and(finProtectorLint($text))->toBe('ok');
})->with([
    'the model after the user class' => [['App\\Models\\Post', 'App\\Models\\Member'], ['App\\Models\\Member', 'App\\Models\\Post']],
    'the model before the user class' => [['App\\Models\\Blog\\Post', 'App\\Models\\User'], ['App\\Models\\Blog\\Post', 'App\\Models\\User']],
    'a lower-case name before a capital that follows it in the alphabet' => [['App\\Models\\article', 'App\\Models\\Member'], ['App\\Models\\article', 'App\\Models\\Member']],
    'a namespace before a name that only begins like it' => [['App\\ModelsArchive\\Post', 'App\\Models\\User'], ['App\\Models\\User', 'App\\ModelsArchive\\Post']],
    'a namespace before one that goes on with a digit' => [['App\\Models2\\Post', 'App\\Models\\User'], ['App\\Models\\User', 'App\\Models2\\Post']],
    'the contract as the user type' => [['App\\Models\\Post', 'Illuminate\\Contracts\\Auth\\Access\\Authorizable'], ['App\\Models\\Post', 'Illuminate\\Contracts\\Auth\\Access\\Authorizable']],
    'the base user class under its alias, after the model' => [['App\\Models\\Post', BaseUser::class], ['App\\Models\\Post', 'Illuminate\\Foundation\\Auth\\User as AuthUser']],
    'the base user class under its alias, before a model that follows it in the alphabet' => [['Modules\\Shop\\Models\\Order', BaseUser::class], ['Illuminate\\Foundation\\Auth\\User as AuthUser', 'Modules\\Shop\\Models\\Order']],
    'the base user class sorted by its own name and not by its alias, which would come first' => [['Billing\\Models\\Invoice', BaseUser::class], ['Billing\\Models\\Invoice', 'Illuminate\\Foundation\\Auth\\User as AuthUser']],
]);

it('writes a policy with no namespace without a namespace line, and imports no class that has none either', function (): void {
    $text = (new PolicyText)->newFile('InvoicePolicy', 'Invoice', BaseUser::class, ['update' => 'invoice.update']);

    expect($text)->toBe("<?php\n\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass InvoicePolicy\n{\n    public function update(AuthUser \$authUser, Invoice \$invoice): bool\n    {\n        return \$authUser->can('invoice.update');\n    }\n}\n")
        ->and(finProtectorLint($text))->toBe('ok');
});

it('writes a class with an empty body where no key is given', function (): void {
    $text = (new PolicyText)->newFile('App\\Policies\\PostPolicy', 'App\\Models\\Post', BaseUser::class, []);

    expect($text)->toBe("<?php\n\nnamespace App\\Policies;\n\nuse App\\Models\\Post;\nuse Illuminate\\Foundation\\Auth\\User as AuthUser;\n\nclass PostPolicy\n{\n}\n")
        ->and(finProtectorLint($text))->toBe('ok');
});

it('takes a class name with a leading backslash as the same class', function (): void {
    $text = new PolicyText;

    expect($text->newFile('\\App\\Policies\\Blog\\PostPolicy', '\\App\\Models\\Blog\\Post', '\\Illuminate\\Foundation\\Auth\\User', ['viewAny' => 'blog.post.viewAny', 'update' => 'blog.post.update']))
        ->toBe(finProtectorSamplePolicy())
        ->and($text->recordVariable('\\App\\Models\\User'))->toBe('user')
        ->and($text->recordVariable('\\App\\Models\\AuthUser'))->toBe('model')
        ->and($text->userAlias('\\Illuminate\\Foundation\\Auth\\User'))->toBe('AuthUser');
});

it('writes a key as PHP itself would, so the editor reads it back as it is', function (string $key): void {
    $text = (new PolicyText)->newFile('App\\Policies\\PostPolicy', 'App\\Models\\Post', BaseUser::class, ['update' => $key]);

    $file = PhpFile::read($text);

    expect($file)->toBeInstanceOf(PhpFile::class)
        ->and(finProtectorLint($text))->toBe('ok')
        ->and($file->strings($file->find('App\\Policies\\PostPolicy'), 'update'))->toBe([$key]);
})->with([
    'a plain key' => ['blog.post.update'],
    'a key with a single quote' => ["editor's.update"],
    'a key with a backslash' => ['acme\\audit.update'],
    'a key that ends with a backslash' => ['acme\\'],
    'a key with a double quote and a dollar sign' => ['"$post".update'],
    'a key in the other format' => ['Update:Post'],
    'a key with a blank and a letter beyond ASCII' => ['post übersicht'],
    'a key with a tab' => ["post\tupdate"],
    'a key with a line break' => ["two\nlines"],
    'a key with a carriage return and a line break' => ["two\r\nlines"],
    'a key with a null byte' => ["null\0byte"],
    'a key with a line break beside what double quotes would read' => ["a\n\"\$b\" {\$c} \\n 'd' \\"],
]);

it('writes an ordinary key in single quotes, as PHP exports it', function (string $key, string $literal): void {
    expect((new PolicyText)->method('update', $key, 'AuthUser', 'Post', 'post'))
        ->toBe("public function update(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can({$literal});\n}");
})->with([
    'a plain key' => ['blog.post.update', "'blog.post.update'"],
    'a key with a single quote' => ["editor's.update", "'editor\\'s.update'"],
    'a key with a backslash' => ['acme\\audit.update', "'acme\\\\audit.update'"],
    'a key with a double quote and a dollar sign' => ['"$post".update', '\'"$post".update\''],
]);

it('keeps every statement on one line, so a key with a line break survives an indentation line by line', function (): void {
    $text = new PolicyText;

    $method = $text->method('update', "two\nlines", 'AuthUser', 'Post', 'post');

    expect($method)->toBe("public function update(AuthUser \$authUser, Post \$post): bool\n{\n    return \$authUser->can(\"two\\nlines\");\n}")
        ->and(substr_count($method, "\n"))->toBe(3);

    $file = $text->newFile('App\\Policies\\PostPolicy', 'App\\Models\\Post', BaseUser::class, ['update' => "two\r\nlines", 'publish' => "null\0byte"]);

    expect($file)->toContain("\n        return \$authUser->can(\"two\\r\\nlines\");\n")
        ->and($file)->toContain("\n        return \$authUser->can(\"null\\000byte\");\n")
        ->and($file)->not->toContain("\r")
        ->and($file)->not->toContain("\0");
});

it('gives the method Laravel calls for an ability, and none where that is no method name', function (string $ability, ?string $method): void {
    expect((new PolicyText)->methodName($ability))->toBe($method);
})->with([
    'a plain ability' => ['update', 'update'],
    'an ability in camel case' => ['forceDeleteAny', 'forceDeleteAny'],
    'an ability with a dash' => ['mark-paid', 'markPaid'],
    'an ability with two dashes' => ['send-test-mail', 'sendTestMail'],
    'an ability with an underscore and no dash, which Laravel leaves alone' => ['mark_paid', 'mark_paid'],
    'an ability with a dash and an underscore' => ['mark-as_paid', 'markAsPaid'],
    'an ability with a letter beyond ASCII' => ['veröffentlichen', 'veröffentlichen'],
    'before, which Laravel asks ahead of every ability' => ['before', null],
    'before in another case' => ['Before', null],
    'a name with two leading underscores' => ['__call', null],
    'the name of a magic method' => ['__invoke', null],
    'a name that starts with a digit' => ['2fa', null],
    'a name with a blank' => ['view any', null],
    'a name with a dot' => ['post.update', null],
    'a name with a colon' => ['Update:Post', null],
    'an empty name' => ['', null],
    'a dash alone' => ['-', null],
    'a name that starts with a digit once its dash is gone' => ['2-fa', null],
]);

it('refuses to write a method for an ability that has no method name', function (string $ability): void {
    $text = new PolicyText;

    expect(fn () => $text->method($ability, 'k', 'AuthUser', 'Post', 'post'))->toThrow(LogicException::class, 'cannot be a method name')
        ->and(fn () => $text->newFile('App\\Policies\\PostPolicy', 'App\\Models\\Post', BaseUser::class, ['update' => 'post.update', $ability => 'k']))->toThrow(LogicException::class, 'cannot be a method name');
})->with(['before', '__call', '2fa', 'view any']);

it('writes texts that PHP compiles', function (string $policy, string $model, string $user): void {
    $keys = [];

    foreach ([...array_keys(LabelResolver::ABILITIES), 'publish', 'mark-paid'] as $ability) {
        $keys[$ability] = 'k.'.$ability;
    }

    $text = (new PolicyText)->newFile($policy, $model, $user, $keys);

    expect(finProtectorLint($text))->toBe('ok')
        ->and(PhpFile::parses($text))->toBeNull()
        ->and(array_keys(finProtectorSignatures($text)))->toBe([...array_keys(LabelResolver::ABILITIES), 'publish', 'markPaid']);
})->with([
    'the sample' => ['App\\Policies\\Blog\\PostPolicy', 'App\\Models\\Blog\\Post', BaseUser::class],
    'the user model\'s own policy' => ['App\\Policies\\UserPolicy', 'App\\Models\\User', BaseUser::class],
    'the base user class as the model' => ['App\\Policies\\UserPolicy', BaseUser::class, BaseUser::class],
    'a package\'s user model' => ['App\\Policies\\Vendor\\Crm\\UserPolicy', 'Acme\\Crm\\Models\\User', BaseUser::class],
    'a model called AuthUser' => ['App\\Policies\\AuthUserPolicy', 'App\\Models\\AuthUser', BaseUser::class],
    'a model called This' => ['App\\Policies\\ThisPolicy', 'App\\Models\\This', BaseUser::class],
    'the contract as the type' => ['App\\Policies\\PostPolicy', 'App\\Models\\Post', Authorizable::class],
    'the contract as the type, for a user model' => ['App\\Policies\\UserPolicy', 'App\\Models\\User', Authorizable::class],
    'a user class of the app as the type' => ['App\\Policies\\PostPolicy', 'App\\Models\\Post', 'App\\Models\\User'],
    'a policy beside its model' => ['App\\Domain\\Billing\\Policies\\InvoicePolicy', 'App\\Domain\\Billing\\Invoice', BaseUser::class],
    'a policy in its model\'s own namespace' => ['App\\Billing\\InvoicePolicy', 'App\\Billing\\Invoice', BaseUser::class],
]);

it('imports Laravel\'s base user class as AuthUser, and any other class under its own short name', function (): void {
    $text = new PolicyText;

    expect($text->userAlias(BaseUser::class))->toBe('AuthUser')
        ->and($text->userAlias(strtolower(BaseUser::class)))->toBe('AuthUser')
        ->and($text->userAlias(Authorizable::class))->toBe('Authorizable')
        ->and($text->userAlias('App\\Models\\User'))->toBe('User')
        ->and($text->userAlias('Operator'))->toBe('Operator');
});
