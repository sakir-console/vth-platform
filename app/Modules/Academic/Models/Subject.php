<?php

namespace App\Modules\Academic\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A global subject, read-only for institutes.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property string $name_en
 * @property int $sort_order
 * @property string $status
 */
class Subject extends Model
{
    use HasUlids;
}
