<?php

namespace App\Modules\Institute\Models;

use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\InstituteType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string|null $name_en
 * @property string|null $eiin
 * @property InstituteType $type
 * @property string $address_line
 * @property string $division
 * @property string $district
 * @property string|null $upazila
 * @property string|null $union_name
 * @property string $contact_phone
 * @property string|null $contact_email
 * @property string $head_name
 * @property string $head_designation
 * @property InstituteStatus $status
 * @property Carbon|null $status_changed_at
 * @property string|null $source_application_id
 * @property Carbon|null $approved_at
 * @property string|null $approved_by_user_id
 * @property Carbon|null $setup_completed_at
 * @property string|null $setup_completed_by_user_id
 * @property Carbon $created_at
 */
class Institute extends Model
{
    use HasUlids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => InstituteType::class,
            'status' => InstituteStatus::class,
            'status_changed_at' => 'datetime',
            'approved_at' => 'datetime',
            'setup_completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<InstituteApplication, $this> */
    public function sourceApplication(): BelongsTo
    {
        return $this->belongsTo(InstituteApplication::class, 'source_application_id');
    }

    /** @return HasMany<InstituteMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(InstituteMembership::class);
    }
}
