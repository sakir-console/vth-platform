<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstructorApplicationOrigin;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Institute-owned professional data about one person teaching at one
 * institute. The person's own account data stays on User.
 *
 * @property string $id
 * @property string $applicant_user_id
 * @property string $institute_id
 * @property InstructorApplicationOrigin $origin
 * @property InstructorApplicationStatus $status
 * @property string|null $designation
 * @property string|null $applicant_message
 * @property Carbon|null $declaration_accepted_at
 * @property int $submission_count
 * @property Carbon|null $first_submitted_at
 * @property Carbon|null $last_submitted_at
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_user_id
 * @property Carbon|null $withdrawn_at
 * @property string|null $created_by_user_id
 * @property string|null $membership_id
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class InstructorApplication extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'origin' => InstructorApplicationOrigin::class,
            'status' => InstructorApplicationStatus::class,
            'declaration_accepted_at' => 'datetime',
            'submission_count' => 'integer',
            'first_submitted_at' => 'datetime',
            'last_submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }

    /** @return BelongsTo<InstituteMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(InstituteMembership::class, 'membership_id');
    }

    /** @return HasMany<InstructorApplicationStatusHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(InstructorApplicationStatusHistory::class, 'application_id');
    }
}
