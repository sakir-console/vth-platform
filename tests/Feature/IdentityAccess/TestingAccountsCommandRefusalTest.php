<?php

/*
 * The testing-only account command must refuse before touching any database
 * unless APP_ENV is exactly "testing" and the database name ends in "_test".
 * These refusal tests never open a database connection.
 */

it('refuses outside the testing environment', function (string $environment) {
    $this->app->instance('env', $environment);
    $this->app['env'] = $environment;

    $this->artisan('vth:testing:auth-accounts')
        ->expectsOutputToContain('Refused')
        ->doesntExpectOutputToContain('vth-test-only-password')
        ->assertFailed();
})->with(['local', 'production', 'staging']);

it('refuses when the database is not a _test database', function (string $database) {
    config(['database.connections.mysql.database' => $database, 'database.connections.mysql.url' => null]);

    $this->artisan('vth:testing:auth-accounts')
        ->expectsOutputToContain('Refused')
        ->assertFailed();
})->with(['vth_platform', 'vth_platform_testing', 'test_vth']);

it('refuses when DB_URL points at another database', function () {
    config(['database.connections.mysql.url' => 'mysql://user@127.0.0.1:3306/vth_platform']);

    $this->artisan('vth:testing:auth-accounts')
        ->expectsOutputToContain('Refused')
        ->assertFailed();
});
