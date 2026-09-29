<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * An option's text and feedback in one locale (read model).
 *
 * @property string $content_check_option_id
 * @property string $locale
 * @property string|null $text
 * @property string|null $feedback
 */
class ContentCheckOptionTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'content_check_option_id';

    protected $keyType = 'string';
}
