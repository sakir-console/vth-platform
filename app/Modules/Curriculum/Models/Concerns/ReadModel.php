<?php

namespace App\Modules\Curriculum\Models\Concerns;

use LogicException;

/**
 * A read model for a translation or link table with a composite primary
 * key. These rows are written only by Actions through the query builder
 * (upsert / delete), so saving or deleting through Eloquent is refused.
 */
trait ReadModel
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        throw new LogicException(static::class.' is a read model; write it through the query builder.');
    }

    public function delete(): ?bool
    {
        throw new LogicException(static::class.' is a read model; write it through the query builder.');
    }

    public function getIncrementing(): bool
    {
        return false;
    }
}
