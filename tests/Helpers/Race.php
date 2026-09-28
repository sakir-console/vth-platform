<?php

/*
| A deterministic interleaving for concurrency tests with committed data
| (CommittedTestData): runs a callback once, right after the first query on
| the default connection that matches a pattern inside a transaction. A
| writer's REPEATABLE READ snapshot is taken by its first plain read (the
| authority re-check), so a callback that commits on the race connection
| there models a competing transaction that commits after the snapshot, for
| example while the writer waits for a lock.
*/

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

if (! function_exists('afterFirstQuery')) {
    /**
     * @param  string  $pattern  a regular expression matched against the SQL
     */
    function afterFirstQuery(string $pattern, Closure $then): void
    {
        $fired = false;
        $default = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $query) use (&$fired, $pattern, $then, $default): void {
            if ($fired || $query->connectionName !== $default || DB::connection($default)->transactionLevel() === 0) {
                return;
            }

            if (preg_match($pattern, $query->sql) === 1) {
                $fired = true;
                $then();
            }
        });
    }
}
