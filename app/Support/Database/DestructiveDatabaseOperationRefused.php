<?php

namespace App\Support\Database;

use RuntimeException;

/**
 * Thrown when a destructive database operation is attempted outside the
 * dedicated automated-test database.
 */
final class DestructiveDatabaseOperationRefused extends RuntimeException
{
    public static function forOperation(string $operation, string $environment, ?string $database): self
    {
        return new self(sprintf(
            'Refusing to run [%s]: destructive database operations require APP_ENV=testing and a database name ending in "_test" (environment: "%s", database: "%s").',
            $operation,
            $environment,
            $database ?? 'unresolved',
        ));
    }
}
