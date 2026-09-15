<?php

namespace Tests;

use App\Support\Database\DestructiveDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\CommittedTestData;

abstract class TestCase extends BaseTestCase
{
    /**
     * Traits that migrate, truncate or write to the database.
     *
     * @var list<class-string>
     */
    private const DATABASE_TRAITS = [
        RefreshDatabase::class,
        LazilyRefreshDatabase::class,
        DatabaseMigrations::class,
        DatabaseTruncation::class,
        DatabaseTransactions::class,
        CommittedTestData::class,
    ];

    /**
     * Refuse to boot any database trait unless the resolved connection is
     * the dedicated test database. Runs before the framework triggers
     * migrate:fresh or opens a transaction.
     */
    protected function setUpTraits()
    {
        $uses = $this->traitsUsedByTest ?? class_uses_recursive(static::class);

        foreach (self::DATABASE_TRAITS as $trait) {
            if (isset($uses[$trait])) {
                DestructiveDatabaseGuard::forApplication($this->app)
                    ->assertPermitted(class_basename($trait));

                break;
            }
        }

        return parent::setUpTraits();
    }
}
