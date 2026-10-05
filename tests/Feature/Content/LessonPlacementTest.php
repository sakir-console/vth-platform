<?php

/*
| Placement of published lessons under a curriculum version (spec §5.9):
| topic lessons follow their topic's lineage into later versions, concept
| lessons follow their concepts, and only published versions are placed.
| The curriculum usage report counts lessons a candidate version would drop.
*/

require_once __DIR__.'/../../Helpers/Content.php';

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Support\CurriculumUsageReport;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Curriculum\Contracts\ReportsCurriculumUsage;
use App\Modules\Curriculum\Models\CurriculumExercise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->curriculum = curriculumFor($this->author);
    $this->outline = publishedOutline($this->curriculum, $this->author, $this->reviewer);
    $this->placement = app(LessonPlacement::class);
});

/** A published topic lesson pinned to the outline's version. */
function publishedTopicLesson(object $test, int $topic = 0, bool $withExercise = false): array
{
    $content = contentFor($test->curriculum, $test->author);
    $version = contentVersionFor($content, $test->outline['version'], $test->author, $test->outline['topics'][$topic], [
        'status' => ContentVersionStatus::Published, 'page_start' => 4, 'page_end' => 6,
    ], $test->reviewer, $withExercise ? $test->outline['exercise'] : null);

    return [$content, $version];
}

it('places a topic lesson under the topic with the same lineage after a republish', function () {
    [$content, $lesson] = publishedTopicLesson($this, 0, true);
    $v1 = $this->outline['version'];

    $underV1 = $this->placement->topicPlacements($this->curriculum->id, $v1->id);
    expect($underV1)->toHaveCount(1)
        ->and($underV1[0]->content_id)->toBe($content->id)
        ->and($underV1[0]->content_version_id)->toBe($lesson->id)
        ->and($underV1[0]->topic_id)->toBe($this->outline['topics'][0]->id)
        ->and($underV1[0]->exercise_id)->toBe($this->outline['exercise']->id)
        ->and($underV1[0]->pinned_curriculum_version_id)->toBe($v1->id);

    $v2 = curriculumVersionFor($this->curriculum, $this->author, ['status' => 'in_review']);
    $topics = copyOutline($v1, $v2);
    $v2 = publishInPlaceOf($v2, $v1, $this->reviewer);
    $mappedTopic = $topics[$this->outline['topics'][0]->lineage_id];
    $mappedExercise = CurriculumExercise::query()->where('curriculum_topic_id', $mappedTopic->id)->sole();

    $underV2 = $this->placement->topicPlacements($this->curriculum->id, $v2->id);
    expect($underV2)->toHaveCount(1)
        ->and($underV2[0]->content_version_id)->toBe($lesson->id)
        ->and($underV2[0]->topic_id)->toBe($mappedTopic->id)
        ->and($underV2[0]->exercise_id)->toBe($mappedExercise->id)
        ->and($underV2[0]->pinned_curriculum_version_id)->toBe($v1->id)
        ->and($this->placement->placedVersionId($this->curriculum->id, $v2->id, $content->id))->toBe($lesson->id);
});

it('hides a topic lesson once its topic lineage is gone, and drops a lost exercise', function () {
    [$first] = publishedTopicLesson($this, 0, true);
    [$second] = publishedTopicLesson($this, 1);
    $v1 = $this->outline['version'];

    $v2 = curriculumVersionFor($this->curriculum, $this->author, ['status' => 'in_review']);
    $topics = copyOutline($v1, $v2, [$this->outline['topics'][1]->lineage_id]);
    CurriculumExercise::query()->where('curriculum_version_id', $v2->id)->delete();
    $v2 = publishInPlaceOf($v2, $v1, $this->reviewer);

    $placed = $this->placement->topicPlacements($this->curriculum->id, $v2->id);

    expect($placed->pluck('content_id')->all())->toBe([$first->id])
        ->and($placed[0]->topic_id)->toBe($topics[$this->outline['topics'][0]->lineage_id]->id)
        ->and($placed[0]->exercise_id)->toBeNull()
        ->and($this->placement->placedVersionId($this->curriculum->id, $v2->id, $second->id))->toBeNull()
        ->and($this->placement->placedContentIds($this->curriculum->id, $v2->id))->toBe([$first->id]);
});

it('places a concept lesson under each of its concepts that the version contains', function () {
    $v1 = $this->outline['version'];
    $content = contentFor($this->curriculum, $this->author, ContentAnchor::Concept);
    $lesson = contentVersionFor($content, $v1, $this->author, null, ['status' => ContentVersionStatus::Published], $this->reviewer);
    contentConceptFor($lesson, $this->outline['concepts']['first']);
    contentConceptFor($lesson, $this->outline['concepts']['second']);

    expect($this->placement->conceptPlacements($this->curriculum->id, $v1->id)->pluck('learning_concept_id')->all())
        ->toBe([$this->outline['concepts']['first']->id, $this->outline['concepts']['second']->id]);

    $v2 = curriculumVersionFor($this->curriculum, $this->author, ['status' => 'in_review']);
    copyOutline($v1, $v2, [], [$this->outline['concepts']['first']->id]);
    $v2 = publishInPlaceOf($v2, $v1, $this->reviewer);

    expect($this->placement->conceptPlacements($this->curriculum->id, $v2->id)->pluck('learning_concept_id')->all())
        ->toBe([$this->outline['concepts']['second']->id]);

    $v3 = curriculumVersionFor($this->curriculum, $this->author, ['status' => 'in_review']);
    copyOutline($v2, $v3, [], [$this->outline['concepts']['second']->id]);
    $v3 = publishInPlaceOf($v3, $v2, $this->reviewer);

    expect($this->placement->conceptPlacements($this->curriculum->id, $v3->id))->toHaveCount(0)
        ->and($this->placement->placedVersionId($this->curriculum->id, $v3->id, $content->id))->toBeNull();
});

it('never places drafts, versions in review, superseded, withdrawn or discarded versions', function () {
    $v1 = $this->outline['version'];
    $topic = $this->outline['topics'][0];
    $statuses = [ContentVersionStatus::Draft, ContentVersionStatus::InReview, ContentVersionStatus::Superseded, ContentVersionStatus::Withdrawn, ContentVersionStatus::Discarded];

    foreach ($statuses as $status) {
        $topicVersion = contentVersionFor(contentFor($this->curriculum, $this->author), $v1, $this->author, $topic, ['status' => $status], $this->reviewer);
        $conceptVersion = contentVersionFor(contentFor($this->curriculum, $this->author, ContentAnchor::Concept), $v1, $this->author, null, ['status' => $status], $this->reviewer);
        contentConceptFor($conceptVersion, $this->outline['concepts']['first']);

        expect($topicVersion->status)->toBe($status);
    }

    expect($this->placement->placedContentIds($this->curriculum->id, $v1->id))->toBe([]);
});

it('counts the lessons a candidate version would no longer place', function () {
    $v1 = $this->outline['version'];
    publishedTopicLesson($this, 0);
    publishedTopicLesson($this, 1);
    $conceptContent = contentFor($this->curriculum, $this->author, ContentAnchor::Concept);
    $conceptLesson = contentVersionFor($conceptContent, $v1, $this->author, null, ['status' => ContentVersionStatus::Published], $this->reviewer);
    contentConceptFor($conceptLesson, $this->outline['concepts']['second']);

    // A draft lesson is never placed, so it is never counted.
    contentVersionFor(contentFor($this->curriculum, $this->author), $v1, $this->author, $this->outline['topics'][1]);

    $keepsAll = curriculumVersionFor($this->curriculum, $this->author);
    copyOutline($v1, $keepsAll);

    $report = app(CurriculumUsageReport::class);
    expect($report->lessonsLosingPlacement($v1, $keepsAll))->toBe(0);

    $keepsAll->forceFill(['status' => 'discarded', 'discarded_at' => now(), 'discarded_by_user_id' => $this->author->id])->save();
    $dropsSecond = curriculumVersionFor($this->curriculum, $this->author);
    copyOutline($v1, $dropsSecond, [$this->outline['topics'][1]->lineage_id], [$this->outline['concepts']['second']->id]);

    expect($report->lessonsLosingPlacement($v1, $dropsSecond))->toBe(2)
        ->and(collect(app()->tagged(ReportsCurriculumUsage::TAG))->map(fn ($reporter) => $reporter::class)->all())->toBe([CurriculumUsageReport::class]);
});

/*
| Phase 5 (spec §5.2, D-203): the `kinds` parameter. The defaults place
| lessons and refreshers only; each constant selects its kinds; the usage
| report counts every kind.
*/

it('places each content kind only under the constants that name it', function () {
    $v1 = $this->outline['version'];
    $byKind = [];

    foreach (ContentKind::cases() as $index => $kind) {
        $content = contentFor($this->curriculum, $this->author, ContentAnchor::Topic, $kind);
        contentVersionFor($content, $v1, $this->author, $this->outline['topics'][$index % 2], ['status' => ContentVersionStatus::Published], $this->reviewer);
        $concept = contentFor($this->curriculum, $this->author, ContentAnchor::Concept, $kind);
        contentConceptFor(contentVersionFor($concept, $v1, $this->author, null, ['status' => ContentVersionStatus::Published], $this->reviewer), $this->outline['concepts']['first']);
        $byKind[$kind->value] = [$content->id, $concept->id];
    }

    $placed = fn (array $kinds): array => $this->placement->placedContentIds($this->curriculum->id, $v1->id, $kinds);
    $of = fn (string ...$kinds): array => collect($kinds)->flatMap(fn (string $kind): array => $byKind[$kind])->sort()->values()->all();

    expect($this->placement->placedContentIds($this->curriculum->id, $v1->id))->toBe($of('lesson', 'refresher'))
        ->and($placed(LessonPlacement::LESSON_KINDS))->toBe($of('lesson', 'refresher'))
        ->and($placed(LessonPlacement::RUN_KINDS))->toBe($of('lesson', 'refresher', 'practice'))
        ->and($placed(LessonPlacement::PRACTICE_KINDS))->toBe($of('practice'))
        ->and($placed(LessonPlacement::BANK_KINDS))->toBe($of('question_set'))
        ->and($placed(LessonPlacement::ALL_KINDS))->toBe($of('lesson', 'refresher', 'practice', 'question_set'))
        ->and($this->placement->topicPlacements($this->curriculum->id, $v1->id)->pluck('content_id')->sort()->values()->all())->toBe(collect([$byKind['lesson'][0], $byKind['refresher'][0]])->sort()->values()->all())
        ->and($this->placement->conceptPlacements($this->curriculum->id, $v1->id, null, LessonPlacement::BANK_KINDS)->pluck('content_id')->all())->toBe([$byKind['question_set'][1]])
        ->and($this->placement->placedVersionId($this->curriculum->id, $v1->id, $byKind['question_set'][0]))->toBeNull()
        ->and($this->placement->placedVersionId($this->curriculum->id, $v1->id, $byKind['question_set'][0], LessonPlacement::BANK_KINDS))->not->toBeNull()
        ->and($this->placement->placedVersionId($this->curriculum->id, $v1->id, $byKind['practice'][1], LessonPlacement::RUN_KINDS))->not->toBeNull();

    // The usage report counts every kind a candidate version would drop.
    $dropsAll = curriculumVersionFor($this->curriculum, $this->author);
    copyOutline($v1, $dropsAll, array_map(fn ($topic) => $topic->lineage_id, $this->outline['topics']), [$this->outline['concepts']['first']->id]);

    expect(app(CurriculumUsageReport::class)->lessonsLosingPlacement($v1, $dropsAll))->toBe(8);
});
