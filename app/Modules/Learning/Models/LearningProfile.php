<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The per-student serialisation row of every learner write (L1). Its
 * updated_at is the student's last learner instant (D-167, D-170).
 *
 * @property string $student_user_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class LearningProfile extends Model
{
    use ReadOnlyModel;

    protected $table = 'learning_profiles';

    protected $primaryKey = 'student_user_id';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
