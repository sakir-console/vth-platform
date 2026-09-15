<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One append-only audit record. Rows are never updated or deleted by the
 * application.
 *
 * @property string $id
 * @property Carbon $occurred_at
 * @property string $actor_type
 * @property string|null $actor_user_id
 * @property string $event
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $institute_id
 * @property array<string, mixed>|null $properties
 * @property string|null $ip_address
 * @property string|null $user_agent
 */
class AuditLog extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'properties' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit records are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit records are append-only.'));
    }
}
