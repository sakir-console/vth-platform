<?php

use App\Support\Database\DestructiveDatabaseGuard;
use App\Support\Database\DestructiveDatabaseOperationRefused;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/*
| These tests never reach a real database. Before each test the default
| connection is pointed at 127.0.0.1:1 (nothing listens there) with a
| non-existent user and no DB_URL. Even if the guard were broken, no
| database operation could succeed. Every test also asserts that no
| connection was opened.
*/

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.url' => null,
        'database.connections.mysql.host' => '127.0.0.1',
        'database.connections.mysql.port' => '1',
        'database.connections.mysql.username' => 'vth_guard_unreachable',
        'database.connections.mysql.password' => '',
        'database.connections.mysql.database' => 'vth_platform',
    ]);

    DB::purge('mysql');
});

afterEach(function () {
    DB::prohibitDestructiveCommands(false);
});

it('boots with the destructive command listener registered', function () {
    expect(Event::hasListeners(CommandStarting::class))->toBeTrue();
});

it('prohibits destructive artisan commands before any connection is opened', function (string $environment, string $database, string $command) {
    config(['database.connections.mysql.database' => $database]);

    (new DestructiveDatabaseGuard($environment, config()))->apply();

    $this->artisan($command)
        ->expectsOutputToContain('prohibited')
        ->assertExitCode(1);

    expect(DB::getConnections())->toBeEmpty();
})->with([
    'local + vth_platform' => ['local', 'vth_platform'],
    'testing + vth_platform' => ['testing', 'vth_platform'],
    'production + vth_platform_test' => ['production', 'vth_platform_test'],
])->with(DestructiveDatabaseGuard::DESTRUCTIVE_COMMANDS);

it('refuses database test traits before they can touch a non-test database', function (string $trait) {
    $probe = match ($trait) {
        RefreshDatabase::class => new class('probe') extends TestCase
        {
            use RefreshDatabase;
        },
        LazilyRefreshDatabase::class => new class('probe') extends TestCase
        {
            use LazilyRefreshDatabase;
        },
        DatabaseMigrations::class => new class('probe') extends TestCase
        {
            use DatabaseMigrations;
        },
        DatabaseTruncation::class => new class('probe') extends TestCase
        {
            use DatabaseTruncation;
        },
        DatabaseTransactions::class => new class('probe') extends TestCase
        {
            use DatabaseTransactions;
        },
    };

    $app = $this->app;
    (fn () => $this->app = $app)->call($probe);

    expect(fn () => (fn () => $this->setUpTraits())->call($probe))
        ->toThrow(DestructiveDatabaseOperationRefused::class);

    expect(DB::getConnections())->toBeEmpty();
})->with([
    RefreshDatabase::class,
    LazilyRefreshDatabase::class,
    DatabaseMigrations::class,
    DatabaseTruncation::class,
    DatabaseTransactions::class,
]);

it('never falls back to SQLite when DB_CONNECTION is absent', function () {
    $fallbacks = [];

    foreach (glob(config_path('*.php')) as $file) {
        preg_match_all("/env\(\s*'DB_CONNECTION'\s*,\s*'([^']+)'\s*\)/", file_get_contents($file), $matches);

        foreach ($matches[1] as $fallback) {
            $fallbacks[basename($file)][] = $fallback;
        }
    }

    expect($fallbacks)->not->toBeEmpty()
        ->and(array_unique(array_merge(...array_values($fallbacks))))->toBe(['mysql'])
        ->and(config('database.default'))->toBe('mysql');
});
