<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\InstituteType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $applicant_user_id
 * @property ApplicationStatus $status
 * @property string|null $institute_name
 * @property string|null $institute_name_en
 * @property bool|null $has_eiin
 * @property string|null $eiin
 * @property InstituteType|null $institute_type
 * @property string|null $address_line
 * @property string|null $division
 * @property string|null $district
 * @property string|null $upazila
 * @property string|null $union_name
 * @property string|null $contact_phone
 * @property string|null $contact_email
 * @property string|null $head_name
 * @property string|null $head_designation
 * @property int $submission_count
 * @property Carbon|null $first_submitted_at
 * @property Carbon|null $last_submitted_at
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_user_id
 * @property Carbon|null $withdrawn_at
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class InstituteApplication extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'has_eiin' => 'boolean',
            'institute_type' => InstituteType::class,
            'submission_count' => 'integer',
            'version' => 'integer',
            'first_submitted_at' => 'datetime',
            'last_submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    /** @return HasMany<InstituteApplicationDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(InstituteApplicationDocument::class, 'application_id');
    }

    /** @return HasMany<InstituteApplicationStatusHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(InstituteApplicationStatusHistory::class, 'application_id');
    }

    /** @return HasOne<Institute, $this> */
    public function institute(): HasOne
    {
        return $this->hasOne(Institute::class, 'source_application_id')->withTrashed();
    }
}
