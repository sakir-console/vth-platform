<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The texts of a check question in one locale (read model): the prompt,
 * the explanation of the end-of-run review and the hint.
 *
 * @property string $content_check_question_id
 * @property string $locale
 * @property string|null $prompt
 * @property string|null $explanation
 * @property string|null $hint
 */
class ContentCheckQuestionTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'content_check_question_id';

    protected $keyType = 'string';
}
