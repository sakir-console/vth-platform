<?php

namespace App\Modules\Learning\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Learning\Enums\ObservationOutcome;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only misconception observation (Phase 5, L12, D-204): one per
 * evidence answer and misconception, `hit` for the linked wrong answer and
 * `clean` for a right answer to a linked question, carrying its run's
 * institute and class subject. The only input of misconception states.
 * Written by AnswerQuestion through the query builder.
 *
 * @property string $id
 * @property string $student_user_id
 * @property string $institute_id
 * @property string $class_subject_id
 * @property string $subject_id
 * @property string $learning_misconception_id
 * @property ObservationOutcome $outcome
 * @property string $learning_run_id
 * @property string $content_version_id
 * @property string $learning_response_id
 * @property bool $response_correct
 * @property bool $response_evidence
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $question_lineage_id
 * @property string $content_check_misconception_link_id
 * @property CarbonImmutable $local_date
 * @property CarbonImmutable $occurred_at
 */
class LearningMisconceptionObservation extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_misconception_observations';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'outcome' => ObservationOutcome::class,
            'response_correct' => 'boolean',
            'response_evidence' => 'boolean',
            'question_type' => CheckQuestionType::class,
            'local_date' => 'immutable_date',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
