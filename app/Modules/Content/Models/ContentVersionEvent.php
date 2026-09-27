<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An append-only history entry of a lesson version.
 *
 * @property string $id
 * @property string $content_version_id
 * @property string $version_author_user_id
 * @property ContentVersionEventType $event
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string $actor_user_id
 * @property string|null $message
 * @property Carbon $occurred_at
 */
class ContentVersionEvent extends Model
{
    use HasUlids;

    public $timestamps = false;

    /** Keeps the microseconds of occurred_at (timestamp(6)), so the history orders by time. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['event' => ContentVersionEventType::class, 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
