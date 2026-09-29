<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The single concept a check question assesses, one of its lesson
 * version's own concepts (read model, T3).
 *
 * @property string $content_check_question_id
 * @property string $content_version_id
 * @property string $learning_concept_id
 */
class ContentCheckQuestionConcept extends Model
{
    use ReadModel;

    public const UPDATED_AT = null;

    protected $primaryKey = 'content_check_question_id';

    protected $keyType = 'string';
}
