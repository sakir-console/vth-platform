<?php

namespace App\Modules\IdentityAccess\Models;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\LoginChannel;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Enums\LoginResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only record of a sign-in attempt for an existing account.
 *
 * @property string $id
 * @property string|null $user_id
 * @property LoginChannel $channel
 * @property IdentityType|null $identifier_type
 * @property LoginResult $result
 * @property LoginFailureReason|null $failure_reason
 * @property Carbon $occurred_at
 */
class LoginHistory extends Model
{
    use HasUlids, Prunable;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'channel',
        'identifier_type',
        'result',
        'failure_reason',
        'ip_address',
        'user_agent',
        'device_name',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => LoginChannel::class,
            'identifier_type' => IdentityType::class,
            'result' => LoginResult::class,
            'failure_reason' => LoginFailureReason::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('occurred_at', '<', now()->subDays((int) config('vth.auth.login_history_retention_days')));
    }
}
