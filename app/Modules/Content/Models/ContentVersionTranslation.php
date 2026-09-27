<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The title and summary of a lesson version in one locale (read model).
 *
 * @property string $content_version_id
 * @property string $locale
 * @property string $title
 * @property string|null $summary
 */
class ContentVersionTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'content_version_id';

    protected $keyType = 'string';
}
