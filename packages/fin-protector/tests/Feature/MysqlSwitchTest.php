<?php

declare(strict_types=1);

/*
 * The harness's own rule for the database a MySQL run may drop tables in and
 * empty. It is asked here whatever database the suite itself runs on.
 */
it('takes only a database that is plainly its own for the MySQL run', function (string $name, bool $taken): void {
    $before = getenv('FIN_PROTECTOR_TEST_DB_DATABASE');
    putenv('FIN_PROTECTOR_TEST_DB_DATABASE='.$name);

    try {
        $given = $this::mysqlDatabase();
    } catch (RuntimeException $exception) {
        $refused = $exception->getMessage();
    } finally {
        putenv($before === false ? 'FIN_PROTECTOR_TEST_DB_DATABASE' : 'FIN_PROTECTOR_TEST_DB_DATABASE='.$before);
    }

    expect($given ?? null)->toBe($taken ? $name : null)
        ->and($refused ?? null)->toBe($taken ? null : 'The MySQL run drops and empties tables before each test, so it only runs on a database of its own, whose name starts with fin_protector_ and ends in _test. Given: '.$name);
})->with([
    'the default name' => ['fin_protector_test', true],
    'a second one of its own' => ['fin_protector_floor_test', true],
    'another project\'s test database' => ['lin_codex_test', false],
    'an app\'s test database' => ['app_test', false],
    'its own name inside another' => ['my_fin_protector_test', false],
    'its own, and not for tests' => ['fin_protector_live', false],
]);
