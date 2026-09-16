<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $institute_id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property AcademicSessionStatus $status
 * @property Carbon|null $activated_at
 * @property string|null $activated_by_user_id
 * @property Carbon|null $closed_at
 * @property string|null $closed_by_user_id
 * @property string $created_by_user_id
 * @property int $version
 */
class AcademicSession extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => AcademicSessionStatus::class,
            'activated_at' => 'datetime',
            'closed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return HasMany<SessionClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SessionClass::class);
    }
}
