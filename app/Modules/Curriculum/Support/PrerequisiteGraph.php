<?php

namespace App\Modules\Curriculum\Support;

/**
 * The prerequisite graph of a curriculum document: an edge (concept,
 * requires) means the concept requires the other one. The graph must be
 * acyclic. The search is deterministic (nodes and edges in key order), so
 * the same document always reports the same cycle.
 */
final class PrerequisiteGraph
{
    private const UNVISITED = 0;

    private const ON_PATH = 1;

    private const DONE = 2;

    /**
     * The keys along the first cycle found, with the first key repeated at
     * the end (for example ["a", "b", "c", "a"]), or null when there is none.
     *
     * @param  list<array{0: string, 1: string}>  $edges  [concept, requires]
     * @return list<string>|null
     */
    public static function cycle(array $edges): ?array
    {
        $next = [];

        foreach ($edges as [$concept, $requires]) {
            $next[$concept][] = $requires;
            $next[$requires] ??= [];
        }

        ksort($next, SORT_STRING);

        foreach ($next as $node => $targets) {
            $targets = array_values(array_unique($targets));
            sort($targets, SORT_STRING);
            $next[$node] = $targets;
        }

        $state = [];

        foreach (array_keys($next) as $start) {
            $start = (string) $start;

            if (($state[$start] ?? self::UNVISITED) !== self::UNVISITED) {
                continue;
            }

            $path = [];
            $cycle = self::visit($start, $next, $state, $path);

            if ($cycle !== null) {
                return $cycle;
            }
        }

        return null;
    }

    /**
     * @param  array<string, list<string>>  $next
     * @param  array<string, int>  $state
     * @param  list<string>  $path
     * @return list<string>|null
     */
    private static function visit(string $node, array $next, array &$state, array &$path): ?array
    {
        $state[$node] = self::ON_PATH;
        $path[] = $node;

        foreach ($next[$node] ?? [] as $target) {
            $target = (string) $target;
            $seen = $state[$target] ?? self::UNVISITED;

            if ($seen === self::ON_PATH) {
                $from = (int) array_search($target, $path, true);

                return [...array_slice($path, $from), $target];
            }

            if ($seen === self::UNVISITED) {
                $cycle = self::visit($target, $next, $state, $path);

                if ($cycle !== null) {
                    return $cycle;
                }
            }
        }

        array_pop($path);
        $state[$node] = self::DONE;

        return null;
    }
}
