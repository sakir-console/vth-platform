<?php

use App\Support\Database\DestructiveDatabaseGuard;
use App\Support\Database\DestructiveDatabaseOperationRefused;
use Illuminate\Config\Repository;
use Illuminate\Console\Events\CommandStarting;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Pure unit tests: no application, no connection, configuration only.
 *
 * @param  array<string, mixed>  $mysql
 * @param  array<string, array<string, mixed>>  $extraConnections
 */
function guardFor(string $environment, array $mysql, array $extraConnections = []): DestructiveDatabaseGuard
{
    return new DestructiveDatabaseGuard($environment, new Repository([
        'database' => [
            'default' => 'mysql',
            'connections' => [
                'mysql' => array_merge(['driver' => 'mysql', 'url' => null, 'database' => 'vth_platform'], $mysql),
                ...$extraConnections,
            ],
        ],
    ]));
}

it('permits destructive operations only for APP_ENV=testing with a _test database', function (string $environment, array $mysql, bool $permitted) {
    expect(guardFor($environment, $mysql)->permits())->toBe($permitted);
})->with([
    'local + vth_platform' => ['local', ['database' => 'vth_platform'], false],
    'local + vth_platform_test' => ['local', ['database' => 'vth_platform_test'], false],
    'production + vth_platform_test' => ['production', ['database' => 'vth_platform_test'], false],
    'testing + vth_platform' => ['testing', ['database' => 'vth_platform'], false],
    'testing + vth_platform_test' => ['testing', ['database' => 'vth_platform_test'], true],
    'Testing (not exactly testing)' => ['Testing', ['database' => 'vth_platform_test'], false],
    'testing + _test not a suffix' => ['testing', ['database' => 'vth_test_platform'], false],
    'testing + uppercase _TEST' => ['testing', ['database' => 'vth_platform_TEST'], false],
    'testing + empty database' => ['testing', ['database' => ''], false],
    'testing + missing database' => ['testing', ['database' => null], false],
]);

it('resolves the database from DB_URL before DB_DATABASE', function (array $mysql, ?string $resolved, bool $permitted) {
    $guard = guardFor('testing', $mysql);

    expect($guard->resolvedDatabaseName())->toBe($resolved)
        ->and($guard->permits())->toBe($permitted);
})->with([
    'DB_URL overrides a test name with a real one' => [
        ['database' => 'vth_platform_test', 'url' => 'mysql://user:secret@127.0.0.1:3306/vth_platform'],
        'vth_platform',
        false,
    ],
    'DB_URL points at the test database' => [
        ['database' => 'vth_platform', 'url' => 'mysql://user:secret@127.0.0.1:3306/vth_platform_test'],
        'vth_platform_test',
        true,
    ],
    'empty DB_URL falls back to DB_DATABASE' => [
        ['database' => 'vth_platform_test', 'url' => ''],
        'vth_platform_test',
        true,
    ],
    'DB_URL without a database path keeps DB_DATABASE' => [
        ['database' => 'vth_platform', 'url' => 'mysql://user:secret@127.0.0.1:3306'],
        'vth_platform',
        false,
    ],
]);

it('refuses unknown or unresolvable connections', function () {
    $guard = guardFor('testing', ['database' => 'vth_platform_test']);

    expect($guard->permits('does_not_exist'))->toBeFalse()
        ->and($guard->resolvedDatabaseName('does_not_exist'))->toBeNull();
});

it('throws a descriptive refusal', function () {
    guardFor('local', ['database' => 'vth_platform'])->assertPermitted('RefreshDatabase');
})->throws(DestructiveDatabaseOperationRefused::class, 'Refusing to run [RefreshDatabase]');

it('refuses a destructive command whose --database option targets a non-test connection', function () {
    $guard = guardFor('testing', ['database' => 'vth_platform_test'], [
        'reporting' => ['driver' => 'mysql', 'url' => null, 'database' => 'vth_platform'],
    ]);

    $guard->handleCommandStarting(new CommandStarting(
        'migrate:fresh',
        new ArrayInput(['--database' => 'reporting']),
        new NullOutput,
    ));
})->throws(DestructiveDatabaseOperationRefused::class, 'vth_platform');

it('refuses every destructive command at runtime outside the test database', function (string $command) {
    guardFor('local', ['database' => 'vth_platform'])
        ->handleCommandStarting(new CommandStarting($command, new ArrayInput([]), new NullOutput));
})->with(DestructiveDatabaseGuard::DESTRUCTIVE_COMMANDS)
    ->throws(DestructiveDatabaseOperationRefused::class);

it('allows destructive commands against the test database and ignores other commands', function () {
    $permitted = guardFor('testing', ['database' => 'vth_platform_test']);
    $refused = guardFor('local', ['database' => 'vth_platform']);

    $permitted->handleCommandStarting(new CommandStarting('migrate:fresh', new ArrayInput([]), new NullOutput));
    $refused->handleCommandStarting(new CommandStarting('route:list', new ArrayInput([]), new NullOutput));

    expect(true)->toBeTrue();
});
