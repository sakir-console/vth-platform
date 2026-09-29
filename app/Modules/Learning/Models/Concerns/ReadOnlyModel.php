<?php

namespace App\Modules\Learning\Models\Concerns;

use LogicException;

/**
 * Every Learning model is read-only (spec §3.0): learner rows are written
 * only by the Learning Actions through the query builder, from one instant
 * per transaction, and the append-only tables are only ever inserted into.
 * Saving, deleting or incrementing through Eloquent is refused. Learner
 * timestamps carry microseconds.
 */
trait ReadOnlyModel
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        throw new LogicException(static::class.' is read-only; learner rows are written by the Learning Actions through the query builder.');
    }

    public function delete(): ?bool
    {
        throw new LogicException(static::class.' is read-only; learner rows are written by the Learning Actions through the query builder.');
    }

    /**
     * @param  string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     * @param  string  $method
     */
    protected function incrementOrDecrement($column, $amount, $extra, $method): int
    {
        throw new LogicException(static::class.' is read-only; learner rows are written by the Learning Actions through the query builder.');
    }

    /**
     * @param  array<string, float|int>  $columns
     * @param  array<string, mixed>  $extra
     */
    protected function incrementOrDecrementEach(array $columns, array $extra, string $method): int
    {
        throw new LogicException(static::class.' is read-only; learner rows are written by the Learning Actions through the query builder.');
    }

    public function getIncrementing(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }
}
