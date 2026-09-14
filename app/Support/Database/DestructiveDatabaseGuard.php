<?php

namespace App\Support\Database;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;

/**
 * Keeps destructive database operations away from every database except the
 * dedicated automated-test database.
 *
 * An operation is permitted only when BOTH hold:
 *  - the application environment is exactly "testing", and
 *  - the resolved database name (DB_URL takes precedence over DB_DATABASE,
 *    exactly as Laravel resolves it) ends with "_test".
 *
 * Anything unresolvable is refused (fail closed).
 */
final class DestructiveDatabaseGuard
{
    /**
     * Commands that drop, truncate or roll back schema or data.
     *
     * @var list<string>
     */
    public const DESTRUCTIVE_COMMANDS = [
        'db:wipe',
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
    ];

    public function __construct(
        private readonly string $environment,
        private readonly Repository $config,
    ) {}

    public static function forApplication(Application $app): self
    {
        return new self($app->environment(), $app->make('config'));
    }

    public function permits(?string $connection = null): bool
    {
        if ($this->environment !== 'testing') {
            return false;
        }

        $database = $this->resolvedDatabaseName($connection);

        return $database !== null && str_ends_with($database, '_test');
    }

    /**
     * Resolve the database name a connection would actually use, honouring
     * DB_URL the same way the framework's connection factory does.
     */
    public function resolvedDatabaseName(?string $connection = null): ?string
    {
        $connection = $connection ?: $this->config->get('database.default');

        if (! is_string($connection) || $connection === '') {
            return null;
        }

        $settings = $this->config->get("database.connections.{$connection}");

        if (! is_array($settings)) {
            return null;
        }

        $database = (new ConfigurationUrlParser)->parseConfiguration($settings)['database'] ?? null;

        return is_string($database) && $database !== '' ? $database : null;
    }

    /**
     * @throws DestructiveDatabaseOperationRefused
     */
    public function assertPermitted(string $operation, ?string $connection = null): void
    {
        if (! $this->permits($connection)) {
            throw DestructiveDatabaseOperationRefused::forOperation(
                $operation,
                $this->environment,
                $this->resolvedDatabaseName($connection),
            );
        }
    }

    /**
     * Enable Laravel's built-in prohibition for the destructive commands
     * unless the default connection is the test database. The framework
     * checks this flag before any connection is opened.
     */
    public function apply(): void
    {
        DB::prohibitDestructiveCommands(! $this->permits());
    }

    /**
     * Runtime re-check for console runs, including an explicit --database
     * option that could point a permitted environment at another database.
     *
     * @throws DestructiveDatabaseOperationRefused
     */
    public function handleCommandStarting(CommandStarting $event): void
    {
        if (! in_array($event->command, self::DESTRUCTIVE_COMMANDS, true)) {
            return;
        }

        $connection = $event->input->getParameterOption('--database', null, true);

        $this->assertPermitted(
            $event->command,
            is_string($connection) && $connection !== '' ? $connection : null,
        );
    }
}
