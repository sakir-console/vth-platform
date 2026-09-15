<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\GuardianRelationship;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A guardian–student relationship verified by one institute. Link
 * verification is separate from phone and email verification. Declined,
 * rejected, withdrawn and revoked links are kept.
 *
 * @property string $id
 * @property string $guardian_user_id
 * @property string|null $student_user_id
 * @property string $institute_id
 * @property GuardianLinkOrigin $origin
 * @property GuardianLinkStatus $status
 * @property GuardianRelationship $relationship
 * @property bool $is_primary
 * @property string|null $requested_student_username
 * @property string|null $source_student_application_id
 * @property string $linked_by_user_id
 * @property string|null $verified_by_user_id
 * @property Carbon|null $verified_at
 * @property Carbon|null $guardian_accepted_at
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_user_id
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by_user_id
 * @property string|null $visible_reason
 * @property string|null $internal_note
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class GuardianStudentLink extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'origin' => GuardianLinkOrigin::class,
            'status' => GuardianLinkStatus::class,
            'relationship' => GuardianRelationship::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'guardian_accepted_at' => 'datetime',
            'decided_at' => 'datetime',
            'revoked_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }
}
