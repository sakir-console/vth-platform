<?php

namespace App\Modules\Curriculum\Support;

use Illuminate\Validation\ValidationException;

/**
 * The structural pre-check of a whole-document save (spec §6.1), run in the
 * Form Request's prepareForValidation() before any validation rule is built,
 * so Laravel never expands wildcard rules over an oversized document. One
 * walk over the decoded input refuses, with 422 at the offending path:
 *
 * - a known collection above its limit (patterns use * for one segment),
 *   and totals of nested collections, reported at a given path;
 * - any other array or object with more than $maxOther entries;
 * - nesting deeper than $maxDepth levels, counting the root object as 1;
 * - more than $maxEntries keys and list elements in the whole document,
 *   reported at `document`.
 *
 * Opaque nodes (patterns like the collections, each with its own bound;
 * O-16, an interactive scene inside a slide row) are not held to the generic
 * limits, which a closed-format subtree checked whole by its own validator
 * (SceneValidator) would trip, and their entries do not count towards the
 * document's. They are bounded all the same, by a maximum of entries and of
 * nesting levels of their own, counted here without recursion and stopped
 * as soon as the bound is passed, so that no node can reach the validator
 * (which Laravel runs over the whole input, flattening it) unbounded.
 */
final class DocumentShape
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    private int $entries = 0;

    /** @var array<string, int> */
    private array $sums = [];

    /**
     * @param  array<string, int>  $collections  pattern => max entries
     * @param  array<string, array{0: string, 1: int}>  $totals  pattern => [report path, max total]
     * @param  array<string, array{0: int, 1: int}>  $opaque  pattern => [max entries, max nesting levels] of nodes that are not walked
     */
    private function __construct(
        private readonly array $collections,
        private readonly array $totals,
        private readonly int $maxOther,
        private readonly int $maxDepth,
        private readonly array $opaque = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $document
     * @param  array<string, int>  $collections
     * @param  array<string, array{0: string, 1: int}>  $totals
     * @param  callable(string): string  $attribute  the display name of a path
     * @param  array<string, array{0: int, 1: int}>  $opaque  pattern => [max entries, max nesting levels] of nodes that are not walked
     *
     * @throws ValidationException
     */
    public static function check(array $document, array $collections, array $totals, int $maxOther, int $maxDepth, int $maxEntries, callable $attribute, array $opaque = []): void
    {
        $shape = new self($collections, $totals, $maxOther, $maxDepth, $opaque);
        $shape->walk($document, [], 1, $attribute);

        foreach ($totals as $pattern => [$path, $max]) {
            if (($shape->sums[$pattern] ?? 0) > $max && ! isset($shape->errors[$path])) {
                $shape->errors[$path][] = (string) __('validation.max.array', ['attribute' => $attribute($path), 'max' => $max]);
            }
        }

        if ($shape->entries > $maxEntries) {
            $shape->errors['document'][] = (string) __('curriculum.validation.too_many_entries');
        }

        if ($shape->errors !== []) {
            throw ValidationException::withMessages($shape->errors);
        }
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @param  list<string>  $segments
     * @param  callable(string): string  $attribute
     */
    private function walk(array $node, array $segments, int $depth, callable $attribute): void
    {
        foreach ($this->opaque as $pattern => [$maxEntries, $maxLevels]) {
            if (self::matches($pattern, $segments)) {
                $this->bound($node, implode('.', $segments), $maxEntries, $maxLevels);

                return;
            }
        }

        $path = implode('.', $segments);
        $count = count($node);
        $this->entries += $count;

        if ($depth > $this->maxDepth) {
            $this->errors[$path === '' ? 'document' : $path][] = (string) __('curriculum.validation.too_deep');

            return;
        }

        $pattern = $this->patternOf($segments);
        $limit = $pattern !== null ? $this->collections[$pattern] : $this->maxOther;

        foreach ($this->totals as $total => $_) {
            if (self::matches($total, $segments)) {
                $this->sums[$total] = ($this->sums[$total] ?? 0) + $count;
            }
        }

        if ($count > $limit) {
            $this->errors[$path === '' ? 'document' : $path][] = (string) __('validation.max.array', ['attribute' => $attribute($path), 'max' => $limit]);

            return;
        }

        foreach ($node as $key => $child) {
            if (is_array($child)) {
                $this->walk($child, [...$segments, (string) $key], $depth + 1, $attribute);
            }
        }
    }

    /**
     * Refuses an opaque node with more than $maxEntries entries (list items
     * and object members, at any depth) or more than $maxLevels nesting
     * levels (the node itself being level 1). Iterative, and it stops at the
     * first entry past a bound, so the cost is bounded by the bound.
     *
     * @param  array<array-key, mixed>  $node
     */
    private function bound(array $node, string $path, int $maxEntries, int $maxLevels): void
    {
        $entries = 0;
        $stack = [[$node, 1]];

        while ($stack !== []) {
            [$current, $level] = array_pop($stack);

            if ($level > $maxLevels) {
                $this->errors[$path][] = (string) __('curriculum.validation.too_deep');

                return;
            }

            $entries += count($current);

            if ($entries > $maxEntries) {
                $this->errors[$path][] = (string) __('curriculum.validation.too_many_entries');

                return;
            }

            foreach ($current as $child) {
                if (is_array($child)) {
                    $stack[] = [$child, $level + 1];
                }
            }
        }
    }

    /**
     * @param  list<string>  $segments
     */
    private function patternOf(array $segments): ?string
    {
        foreach (array_keys($this->collections) as $pattern) {
            if (self::matches($pattern, $segments)) {
                return $pattern;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $segments
     */
    private static function matches(string $pattern, array $segments): bool
    {
        $parts = explode('.', $pattern);

        if (count($parts) !== count($segments)) {
            return false;
        }

        foreach ($parts as $i => $part) {
            if ($part !== '*' && $part !== $segments[$i]) {
                return false;
            }
        }

        return true;
    }
}
