<?php

declare(strict_types=1);

use Illuminate\Translation\MessageSelector;

/**
 * The languages the package ships beside English. A row names the script
 * the language's lines are written in, as the inside of a character class,
 * or null where no script is asked for: a language in Latin letters. Then
 * come the lines that are rightly the same as the English ones, each as
 * "file.key": "roles.form.name" where the language says "Name" too. A
 * language gets its row here before its two files are written, and whoever
 * writes the files adds to the second list of that row and to nothing else
 * in this file.
 *
 * @return array<string, array{0: string|null, 1: list<string>}>
 */
function finProtectorLocales(): array
{
    return [
        'hu' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'cs' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'sk' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'pl' => [null, ['editor.panel', 'roles.form.guard', 'roles.table.guard']],
        'hr' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'bs' => [null, ['editor.panel', 'roles.form.guard', 'roles.table.guard']],
        'sl' => [null, ['roles.form.guard', 'roles.table.guard']],
        'sr_Latn' => [null, ['editor.panel', 'roles.form.guard', 'roles.table.guard']],
        'ro' => [null, ['editor.general', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'sq' => [null, ['editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'lt' => [null, ['roles.form.guard', 'roles.table.guard']],
        'lv' => [null, ['roles.form.guard', 'roles.table.guard']],
        'de' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.name', 'roles.form.guard', 'roles.table.name', 'roles.table.guard', 'editor.filters.app', 'editor.filters.types.widget']],
        'nl' => [null, ['editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.type', 'editor.filters.app', 'editor.filters.types.resource', 'editor.filters.types.widget']],
        'da' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.type', 'editor.filters.app', 'editor.filters.types.widget']],
        'nb' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.type', 'editor.filters.app', 'editor.filters.types.widget']],
        'sv' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.app', 'editor.filters.types.widget']],
        'fi' => [null, ['editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'fr' => [null, ['editor.types.page', 'editor.types.widget', 'editor.collisions.names.page', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'roles.table.permissions', 'editor.filters.type', 'editor.filters.types.page', 'editor.filters.types.widget']],
        'es' => [null, ['editor.general', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.model.plural_label', 'roles.form.guard', 'roles.table.guard', 'roles.select.label', 'editor.filters.types.widget']],
        'ca' => [null, ['editor.general', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'it' => [null, ['editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'pt' => [null, ['editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'pt_BR' => [null, ['editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'ru' => ['\p{Cyrillic}', ['roles.form.guard', 'roles.table.guard']],
        'uk' => ['\p{Cyrillic}', ['roles.form.guard', 'roles.table.guard']],
        'bg' => ['\p{Cyrillic}', ['roles.form.guard', 'roles.table.guard']],
        'mk' => ['\p{Cyrillic}', ['roles.form.guard', 'roles.table.guard']],
        'sr_Cyrl' => ['\p{Cyrillic}', ['roles.form.guard', 'roles.table.guard']],
        'mn' => ['\p{Cyrillic}', ['roles.form.guard', 'roles.table.guard']],
        'el' => ['\p{Greek}', ['roles.form.guard', 'roles.table.guard']],
        'ka' => ['\p{Georgian}', ['roles.form.guard', 'roles.table.guard']],
        'ar' => ['\p{Arabic}', ['roles.form.guard', 'roles.table.guard']],
        'fa' => ['\p{Arabic}', ['roles.form.guard', 'roles.table.guard']],
        'ur' => ['\p{Arabic}', ['roles.form.guard', 'roles.table.guard']],
        'he' => ['\p{Hebrew}', ['roles.form.guard', 'roles.table.guard']],
        'ckb' => ['\p{Arabic}', ['roles.form.guard', 'roles.table.guard']],
        'ku' => [null, ['roles.form.guard', 'roles.table.guard']],
        'tr' => [null, ['roles.form.guard', 'roles.table.guard']],
        'az' => [null, ['roles.form.guard', 'roles.table.guard']],
        'uz' => [null, ['roles.form.guard', 'roles.table.guard']],
        'vi' => [null, ['editor.panel', 'roles.form.guard', 'roles.table.guard']],
        'id' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'ms' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.types.widget']],
        'hi' => ['\p{Devanagari}', ['roles.form.guard', 'roles.table.guard']],
        'ne' => ['\p{Devanagari}', ['roles.form.guard', 'roles.table.guard']],
        'bn' => ['\p{Bengali}', ['roles.form.guard', 'roles.table.guard']],
        'lus' => [null, ['editor.panel', 'editor.types.widget', 'editor.collisions.names.widget', 'roles.form.guard', 'roles.table.guard', 'editor.filters.package', 'editor.filters.app', 'editor.filters.types.resource', 'editor.filters.types.widget']],
        'th' => ['\p{Thai}', ['roles.form.guard', 'roles.table.guard']],
        'km' => ['\p{Khmer}', ['roles.form.guard', 'roles.table.guard']],
        'my' => ['\p{Myanmar}', ['roles.form.guard', 'roles.table.guard']],
        'am' => ['\p{Ethiopic}', ['roles.form.guard', 'roles.table.guard']],
        'ja' => ['\p{Han}\p{Hiragana}\p{Katakana}', []],
        'ko' => ['\p{Hangul}', []],
        'zh_CN' => ['\p{Han}', ['roles.form.guard', 'roles.table.guard']],
        'zh_TW' => ['\p{Han}', ['roles.form.guard', 'roles.table.guard']],
        'zh_HK' => ['\p{Han}', ['roles.form.guard', 'roles.table.guard']],
        'sw' => [null, ['roles.form.guard', 'roles.table.guard']],
    ];
}

/**
 * Words a translation keeps as they are: names of code, which a reader
 * types or looks for.
 *
 * @return list<string>
 */
function finProtectorWordsThatStay(): array
{
    return ['before()', 'spatie/laravel-permission', 'spatie', 'key:', 'keys:', 'overrides', 'config/fin-protector.php'];
}

/**
 * One of the package's two language files for a locale, or null when it is not there or is no array.
 *
 * @return array<string, mixed>|null
 */
function finProtectorLangFile(string $locale, string $file): ?array
{
    $path = dirname(__DIR__, 2).'/resources/lang/'.$locale.'/'.$file.'.php';
    $lines = is_file($path) ? include $path : null;

    return is_array($lines) ? $lines : null;
}

/**
 * @param  array<string, mixed>  $lines
 *
 * @return array<string, string>
 */
function finProtectorFlat(array $lines, string $prefix = ''): array
{
    $flat = [];

    foreach ($lines as $key => $value) {
        $flat += is_array($value) ? finProtectorFlat($value, $prefix.$key.'.') : [$prefix.$key => is_string($value) ? $value : '('.gettype($value).')'];
    }

    return $flat;
}

/**
 * How many plural forms Laravel uses for a locale: one more than the highest
 * place its selector ever answers. One for a code it does not know.
 */
function finProtectorForms(string $locale): int
{
    $selector = new MessageSelector;

    return max(array_map(fn (int $number): int => $selector->getPluralIndex($locale, $number), range(0, 200))) + 1;
}

/**
 * The condition a segment starts with, as Laravel 12.0 reads it: at the very start, with no blank before it.
 */
function finProtectorCondition(string $segment): ?string
{
    return preg_match('/^[\{\[]([^\[\]\{\}]*)[\}\]]/', $segment, $found) === 1 ? $found[0] : null;
}

/**
 * Whether a text holds a word that stays, standing by itself: "key:" is not
 * found in ":key:", which is a placeholder and a colon.
 */
function finProtectorHasWord(string $text, string $word): bool
{
    return preg_match('/(?<![:A-Za-z0-9_])'.preg_quote($word, '/').'/', $text) === 1;
}

/**
 * The placeholders of a text, each under the English name it starts with:
 * Laravel fills ":panel" in ":panelben" and leaves the ending where it is.
 * One that starts with no English name is kept under its own.
 *
 * @param  list<string>  $known  the names the English line uses
 *
 * @return list<string>
 */
function finProtectorPlaceholders(string $text, array $known): array
{
    preg_match_all('/:([a-z_]+)/', $text, $found);
    $names = [];

    foreach ($found[1] as $name) {
        $starts = array_filter($known, fn (string $candidate): bool => str_starts_with($name, $candidate));
        usort($starts, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $names[] = $starts[0] ?? $name;
    }

    $names = array_values(array_unique($names));
    sort($names);

    return $names;
}

/**
 * A line as its letters and digits alone, in small letters: two lines that
 * differ in capitals and punctuation only are one line here.
 */
function finProtectorFolded(string $line): string
{
    return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $line));
}

/**
 * What is left of a line once its placeholders, with what is glued to them, and the words that stay are taken out.
 */
function finProtectorOwnWords(string $line): string
{
    return (string) preg_replace('/:[a-z_]+/', '', str_replace(finProtectorWordsThatStay(), '', $line));
}

/**
 * What is wrong with a language file, held against the English one. An
 * empty list for a file that is complete and well formed. What no check
 * here can tell: whether a line means what the English one means, and
 * whether the forms of a plural line stand in the order Laravel reads them.
 *
 * @param  array<string, mixed>  $english
 * @param  array<string, mixed>  $translated
 * @param  string|null  $script  the inside of a character class, or null where no script is asked for
 * @param  list<string>  $same  the keys of this file whose line may be the English one
 *
 * @return list<string>
 */
function finProtectorLocaleProblems(array $english, array $translated, string $locale, ?string $script = null, array $same = []): array
{
    $english = finProtectorFlat($english);
    $translated = finProtectorFlat($translated);
    $problems = [];

    foreach (array_keys(array_diff_key($english, $translated)) as $key) {
        $problems[] = $key.': missing';
    }

    foreach (array_keys(array_diff_key($translated, $english)) as $key) {
        $problems[] = $key.': not in the English file';
    }

    foreach ($same as $key) {
        if (! isset($english[$key], $translated[$key]) || finProtectorFolded($translated[$key]) !== finProtectorFolded($english[$key])) {
            $problems[] = $key.': listed as the same as English, and is not';
        }
    }

    foreach (array_intersect_key($translated, $english) as $key => $line) {
        $source = explode('|', $english[$key]);
        $segments = explode('|', $line);
        $conditions = array_map(finProtectorCondition(...), $source);
        $known = finProtectorPlaceholders($english[$key], []);
        $names = fn (string $text): array => finProtectorPlaceholders($text, $known);

        // The glue between the names of a list is the one kind of line that begins or ends with a blank.
        if ($line === '' || ($english[$key] === trim($english[$key]) && $line !== trim($line))) {
            $problems[] = $key.': empty, or a blank at an end';
        }

        if (array_diff($names($line), $known) !== []) {
            $problems[] = $key.': placeholders '.implode(',', $names($line)).' for '.implode(',', $known);
        }

        foreach (finProtectorWordsThatStay() as $word) {
            if (finProtectorHasWord($english[$key], $word) && ! finProtectorHasWord($line, $word)) {
                $problems[] = $key.': '.$word.' has to stay as it is';
            }
        }

        // A line with words of its own is judged by itself: left in English, or written in other letters than the language's.
        if ($locale !== 'en' && preg_match('/\p{L}/u', finProtectorOwnWords($english[$key])) === 1 && ! in_array($key, $same, true)) {
            $own = finProtectorOwnWords($line);

            // Other capitals or a full stop make no translation of an English line.
            if (finProtectorFolded($line) === finProtectorFolded($english[$key])) {
                $problems[] = $key.': the English line, word for word';
            } elseif ($script !== null && preg_match_all('/['.$script.']/u', $own) * 2 < preg_match_all('/\p{L}/u', $own)) {
                $problems[] = $key.': fewer than half of its letters are of the language\'s own script';
            }
        }

        if (count($source) === 1) {
            if (count($segments) !== 1) {
                $problems[] = $key.': a pipe in a line that is no choice';
            } elseif ($names($line) !== $known) {
                $problems[] = $key.': placeholders '.implode(',', $names($line)).' for '.implode(',', $known);
            }

            continue;
        }

        if (! in_array(null, $conditions, true)) {
            // Wording that switches on a number it does not print: the same cases as in English, in every language.
            if (array_map(finProtectorCondition(...), $segments) !== $conditions) {
                $problems[] = $key.': conditions differ from '.implode(' ', $conditions);

                continue;
            }

            // Each case stands for the English case under the same condition, and carries what that one carries.
            foreach ($segments as $place => $segment) {
                if ($names($segment) !== $names($source[$place])) {
                    $problems[] = $key.': the case '.$conditions[$place].' has the placeholders '.implode(',', $names($segment)).' for '.implode(',', $names($source[$place]));
                }
            }

            // A number beside a noun needs the language's plural forms, and cases cannot give them: 21 takes the form of 1 in Russian.
            if (str_contains($english[$key], ':count')) {
                $problems[] = $key.': a number is printed in a line chosen by conditions';
            }

            continue;
        }

        // A number printed beside a noun, or wording that follows one: as many plain forms as the language has, and no condition.
        if (count($segments) !== finProtectorForms($locale)) {
            $problems[] = $key.': '.count($segments).' forms, '.$locale.' has '.finProtectorForms($locale);
        }

        // Every form carries what every English form carries: one that drops ":keys" would print no key for the numbers it is read for.
        $every = array_values(array_intersect(...array_map($names, $source)));

        foreach ($segments as $place => $segment) {
            if (trim($segment) === '' || preg_match('/^\s*[\{\[]/', $segment) === 1) {
                $problems[] = $key.': an empty form, or a condition in a plain choice';
            } elseif (array_diff($every, $names($segment)) !== []) {
                $problems[] = $key.': form '.($place + 1).' lacks '.implode(',', array_diff($every, $names($segment)));
            }
        }
    }

    return array_values(array_unique($problems));
}

/**
 * A made-up English file with one line of each kind, and a translation of it for a locale that is right.
 *
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function finProtectorMadeUpFiles(string $locale): array
{
    $english = [
        'name' => 'Name',
        'glue' => ', ',
        'holds' => 'Held by :user',
        'count' => ':count role|:count roles',
        'offered' => 'A key was not offered: :keys.|Keys were not offered: :keys.',
        'cases' => '{2} :names are one. Ticking one ticks the other.|[3,*] :names are one. Ticking one ticks the others.',
        'fix' => ':key: pin a key of its own, with key: in its attribute.',
        'policy' => ['before' => 'The policy has a before() method.'],
    ];

    $forms = ['de' => ':count Rolle|:count Rollen', 'ru' => ':count роль|:count роли|:count ролей', 'ja' => 'ロール :count 件', 'sr_Cyrl' => 'Улоге: :count', 'ar' => 'لا أدوار :count|دور :count|دوران :count|:count أدوار|:count دورًا|:count دور'][$locale];
    $letter = ['de' => 'ä', 'ru' => 'я', 'ja' => 'の', 'sr_Cyrl' => 'ж', 'ar' => 'ع'][$locale];

    return [$english, [
        'name' => 'N'.$letter.$letter,
        'glue' => ', ',
        'holds' => $letter.' :user',
        'count' => $forms,
        'offered' => implode('|', array_fill(0, finProtectorForms($locale), $letter.': :keys.')),
        'cases' => '{2} :names '.$letter.'.|[3,*] :names '.$letter.$letter.'.',
        'fix' => ':key: '.$letter.' key: '.$letter,
        'policy' => ['before' => $letter.' before() '.$letter],
    ]];
}

it('finds nothing wrong with a made-up file that has the plural forms Laravel uses for its language', function (string $locale, ?string $script, int $forms): void {
    [$english, $translated] = finProtectorMadeUpFiles($locale);

    expect(finProtectorForms($locale))->toBe($forms)
        ->and(finProtectorLocaleProblems($english, $translated, $locale, $script))->toBe([]);
})->with([
    'German, two forms' => ['de', null, 2],
    'Russian, three forms' => ['ru', '\p{Cyrillic}', 3],
    'Japanese, one form' => ['ja', '\p{Han}\p{Hiragana}\p{Katakana}', 1],
    'Serbian under a code Laravel does not know, so one form' => ['sr_Cyrl', '\p{Cyrillic}', 1],
    'Arabic, six forms' => ['ar', '\p{Arabic}', 6],
]);

it('names what is wrong with a made-up file', function (string $locale, ?string $script, Closure $spoil, string $problem, array $same = []): void {
    [$english, $translated] = finProtectorMadeUpFiles($locale);

    expect(finProtectorLocaleProblems($english, $spoil($translated), $locale, $script, $same))->toBe([$problem]);
})->with([
    'a line is missing' => ['de', null, fn (array $lines): array => array_diff_key($lines, ['name' => 0]), 'name: missing'],
    'a line English does not have' => ['de', null, fn (array $lines): array => $lines + ['extra' => 'Mehr'], 'extra: not in the English file'],
    'an empty line' => ['de', null, fn (array $lines): array => ['name' => ''] + $lines, 'name: empty, or a blank at an end'],
    'a blank at the end of a line' => ['de', null, fn (array $lines): array => ['name' => 'Nä '] + $lines, 'name: empty, or a blank at an end'],
    'a placeholder that was translated' => ['de', null, fn (array $lines): array => ['holds' => 'ä :benutzer'] + $lines, 'holds: placeholders benutzer for user'],
    'a placeholder that was left out' => ['de', null, fn (array $lines): array => ['holds' => 'ää'] + $lines, 'holds: placeholders  for user'],
    'a placeholder English does not have, in one form of a plural line' => ['de', null, fn (array $lines): array => ['offered' => 'ä: :keys :mehr.|ää: :keys.'] + $lines, 'offered: placeholders keys,mehr for keys'],
    'a word of code that was translated' => ['de', null, fn (array $lines): array => ['policy' => ['before' => 'ä vorher() ä']] + $lines, 'policy.before: before() has to stay as it is'],
    'a word of code that is there only as a placeholder and a colon' => ['de', null, fn (array $lines): array => ['fix' => ':key: ä Schlüssel: ä'] + $lines, 'fix: key: has to stay as it is'],
    'two forms in Russian, which has three' => ['ru', '\p{Cyrillic}', fn (array $lines): array => ['count' => ':count роль|:count ролей'] + $lines, 'count: 2 forms, ru has 3'],
    'two forms in Japanese, which has one' => ['ja', '\p{Han}\p{Hiragana}\p{Katakana}', fn (array $lines): array => ['count' => 'ロール :count 件|ロール :count 件'] + $lines, 'count: 2 forms, ja has 1'],
    'three forms under a code Laravel does not know' => ['sr_Cyrl', '\p{Cyrillic}', fn (array $lines): array => ['count' => ':count улога|:count улоге|:count улога'] + $lines, 'count: 3 forms, sr_Cyrl has 1'],
    'a form that drops what another form keeps' => ['de', null, fn (array $lines): array => ['offered' => 'ä: :keys.|ää.'] + $lines, 'offered: form 2 lacks keys'],
    'a blank before a condition, which Laravel 12.0 reads as text' => ['de', null, fn (array $lines): array => ['cases' => '{2} :names ä.| [3,*] :names ää.'] + $lines, 'cases: conditions differ from {2} [3,*]'],
    'other conditions than English has' => ['de', null, fn (array $lines): array => ['cases' => '{1} :names ä.|[2,*] :names ää.'] + $lines, 'cases: conditions differ from {2} [3,*]'],
    'a case that drops what its English case carries' => ['de', null, fn (array $lines): array => ['cases' => '{2} :names ä.|[3,*] ää.'] + $lines, 'cases: the case [3,*] has the placeholders  for names'],
    'a condition in a plain choice' => ['de', null, fn (array $lines): array => ['count' => '{1} :count Rolle|:count Rollen'] + $lines, 'count: an empty form, or a condition in a plain choice'],
    'a pipe in a line that is no choice' => ['de', null, fn (array $lines): array => ['name' => 'Nä|Nää'] + $lines, 'name: a pipe in a line that is no choice'],
    'a line left in Latin letters in a language with a script of its own' => ['ru', '\p{Cyrillic}', fn (array $lines): array => ['name' => 'Imya'] + $lines, 'name: fewer than half of its letters are of the language\'s own script'],
    'an English line with one letter of the script put in' => ['ru', '\p{Cyrillic}', fn (array $lines): array => ['holds' => 'Held bу :user'] + $lines, 'holds: fewer than half of its letters are of the language\'s own script'],
    'one line left in English, in a language written in Latin letters' => ['de', null, fn (array $lines): array => ['name' => 'Name'] + $lines, 'name: the English line, word for word'],
    'one line left in English but for its capitals and a full stop' => ['de', null, fn (array $lines): array => ['name' => 'name.'] + $lines, 'name: the English line, word for word'],
    'one line left in English, in a language with a script of its own' => ['ru', '\p{Cyrillic}', fn (array $lines): array => ['holds' => 'Held by :user'] + $lines, 'holds: the English line, word for word'],
    'a line listed as the same as English that is not' => ['de', null, fn (array $lines): array => $lines, 'name: listed as the same as English, and is not', ['name']],
    'a line listed as the same as English that the file does not have' => ['de', null, fn (array $lines): array => $lines, 'nowhere: listed as the same as English, and is not', ['nowhere']],
]);

it('finds nothing wrong with a line that is right', function (string $locale, ?string $script, Closure $change, array $same = []): void {
    [$english, $translated] = finProtectorMadeUpFiles($locale);

    expect(finProtectorLocaleProblems($english, $change($translated), $locale, $script, $same))->toBe([]);
})->with([
    'an ending glued to a placeholder, which Laravel fills all the same' => ['de', null, fn (array $lines): array => ['holds' => 'ä :userin', 'offered' => 'ä: :keysen.|ää: :keysen.'] + $lines],
    'a word that is the same in both languages, listed as such' => ['de', null, fn (array $lines): array => ['name' => 'Name'] + $lines, ['name']],
    'a word that is the same but for its capital, listed as such' => ['de', null, fn (array $lines): array => ['name' => 'name'] + $lines, ['name']],
    'a word kept in Latin letters in a language with a script of its own, listed as such' => ['ru', '\p{Cyrillic}', fn (array $lines): array => ['name' => 'Name'] + $lines, ['name']],
    'a Latin term inside a line that is in the language\'s script' => ['ru', '\p{Cyrillic}', fn (array $lines): array => ['holds' => 'Держит Gate :user'] + $lines],
    'either script where the row asks for none' => ['ru', null, fn (array $lines): array => ['name' => 'Imya'] + $lines],
    'the glue of a list, which has no word and is the same everywhere' => ['de', null, fn (array $lines): array => ['glue' => ', '] + $lines],
]);

it('refuses a number printed in a line whose wording is chosen by conditions', function (): void {
    $english = ['holders' => '{0} Nobody holds it.|{1} :count user holds it.|[2,*] :count users hold it.'];

    expect(finProtectorLocaleProblems($english, $english, 'en'))->toBe(['holders: a number is printed in a line chosen by conditions']);
});

it('has both files for a language, with every line of the English ones and no other, the same placeholders in every form, each plural line in the forms Laravel uses for it, and no line left in English that is not listed as the same', function (string $locale): void {
    [$script, $same] = $locale === 'en' ? [null, []] : finProtectorLocales()[$locale];

    // A listed line names one of the two files.
    expect(array_values(array_filter($same, fn (string $key): bool => ! str_starts_with($key, 'editor.') && ! str_starts_with($key, 'roles.'))))->toBe([]);

    foreach (['editor', 'roles'] as $file) {
        $english = finProtectorLangFile('en', $file);
        $translated = finProtectorLangFile($locale, $file);
        $listed = array_values(array_map(fn (string $key): string => substr($key, strlen($file) + 1), array_filter($same, fn (string $key): bool => str_starts_with($key, $file.'.'))));

        expect($english)->toBeArray()
            ->and($translated)->toBeArray('resources/lang/'.$locale.'/'.$file.'.php is not there, or returns no array')
            ->and(finProtectorLocaleProblems($english, $translated, $locale, $script, $listed))->toBe([], $locale.'/'.$file.'.php');
    }
})->with(fn (): array => ['en', ...array_keys(finProtectorLocales())]);

it('reads every plural line of a language as one sentence with its number in it, through the package\'s own translator, for each number from 0 to 30', function (string $locale): void {
    $translator = app('translator');

    foreach (['editor', 'roles'] as $file) {
        foreach (finProtectorFlat((array) finProtectorLangFile('en', $file)) as $key => $line) {
            $segments = explode('|', $line);

            // The lines with plain forms: the others are chosen by cases that are the same in every language.
            if (count($segments) === 1 || finProtectorCondition($segments[0]) !== null) {
                continue;
            }

            foreach (range(0, 30) as $number) {
                $said = $translator->choice('fin-protector::'.$file.'.'.$key, $number, ['count' => $number], $locale);

                expect($said)->not->toBe('fin-protector::'.$file.'.'.$key, $locale.' '.$key)
                    ->and($said)->not->toContain('|', ':count')
                    ->and(trim($said))->not->toBe('');

                if (str_contains($line, ':count')) {
                    expect($said)->toContain((string) $number);
                }
            }
        }
    }

    // The translator finds the file where the package put it: a line with no placeholder comes back as the file has it.
    expect($translator->get('fin-protector::roles.form.name', [], $locale))->toBe(finProtectorLangFile($locale, 'roles')['form']['name'] ?? null);
})->with(fn (): array => ['en', ...array_keys(finProtectorLocales())]);

it('ships a folder for English and for each language listed, and no other', function (): void {
    $folders = array_map('basename', glob(dirname(__DIR__, 2).'/resources/lang/*', GLOB_ONLYDIR) ?: []);
    $listed = ['en', ...array_keys(finProtectorLocales())];
    sort($folders);
    sort($listed);

    expect($folders)->toBe($listed);
});

it('ships the 58 languages the role screen is promised in, beside English', function (): void {
    $promised = ['am', 'ar', 'az', 'bg', 'bn', 'bs', 'ca', 'ckb', 'cs', 'da', 'de', 'el', 'en', 'es', 'fa', 'fi', 'fr', 'he', 'hi', 'hr', 'hu', 'id', 'it', 'ja', 'ka', 'km', 'ko', 'ku', 'lt', 'lus', 'lv', 'mk', 'mn', 'ms', 'my', 'nb', 'ne', 'nl', 'pl', 'pt', 'pt_BR', 'ro', 'ru', 'sk', 'sl', 'sq', 'sr_Cyrl', 'sr_Latn', 'sv', 'sw', 'th', 'tr', 'uk', 'ur', 'uz', 'vi', 'zh_CN', 'zh_HK', 'zh_TW'];
    $listed = ['en', ...array_keys(finProtectorLocales())];
    sort($listed);

    expect(finProtectorLocales())->toHaveCount(58)
        ->and($listed)->toBe($promised);
});

it('says that nobody holds a role, and that no declaration is mistaken, in a line of its own that no number chooses', function (): void {
    expect(__('fin-protector::roles.delete.nobody'))->toBe('Nobody holds this role.')
        ->and(__('fin-protector::editor.findings.none'))->toBe('No mistakes in permission declarations (shown because debug is on)')
        ->and(trans_choice('fin-protector::roles.delete.description', 1, ['count' => 1]))->toBe('1 user holds this role and loses it when it is deleted.')
        ->and(trans_choice('fin-protector::roles.delete.description', 3, ['count' => 3]))->toBe('3 users hold this role and lose it when it is deleted.')
        ->and(trans_choice('fin-protector::editor.findings.heading', 1, ['count' => 1]))->toBe('1 mistake in permission declarations (shown because debug is on)')
        ->and(trans_choice('fin-protector::editor.findings.heading', 2, ['count' => 2]))->toBe('2 mistakes in permission declarations (shown because debug is on)');
});
