<?php

/*
| The Studio misconception catalogue (Phase 5, C1, spec §7.2, D-223): the
| shown version (requested, else current, else the open draft, else none),
| usage counts of authored content placed under the current published
| version per kind (linked lesson and bank questions, practice sets), the
| warnings, the query allow-list, 401/403/404, no learner-derived keys and
| a fixed number of queries.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Phase5.php';

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumVersionMisconception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const P5_CATALOGUE_STRUCTURE = [
    'curriculum' => ['id', 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'subject' => ['id', 'key', 'name', 'name_en']],
    'curriculum_version' => ['id', 'version_number', 'status', 'textbook_edition'],
    'misconceptions' => ['*' => [
        'learning_misconception_id', 'key', 'position', 'concept' => ['learning_concept_id', 'key', 'name' => ['bn', 'en']],
        'title' => ['bn', 'en'], 'learner_title' => ['bn', 'en'], 'usage' => ['lesson_questions', 'bank_questions', 'practice_sets'], 'warnings',
    ]],
];

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
    $this->m1 = p5MisconceptionFor($this->outline['version'], $this->outline['concepts']['first'], 'test_times_as_plus', $this->author);
    $this->m2 = p5MisconceptionFor($this->outline['version'], $this->outline['concepts']['second'], 'test_second_mistake', $this->author);
});

/**
 * A content of the kind on the outline's first topic, pinned to the
 * outline's version, with one choice question per misconception whose
 * wrong option is linked to it.
 *
 * @param  list<CurriculumVersionMisconception>  $links
 */
function p5CatalogueContent(object $test, ContentKind $kind, array $links, string $status = 'published', ContentAnchor $anchor = ContentAnchor::Topic): ContentVersion
{
    $content = contentFor($test->outline['curriculum'], $test->author, $anchor, $kind);
    $version = contentVersionFor($content, $test->outline['version'], $test->author, $anchor === ContentAnchor::Topic ? $test->outline['topics'][0] : null, ['status' => $status], $test->reviewer);
    contentConceptFor($version, $test->outline['concepts']['first']);

    foreach ($links as $index => $misconception) {
        $question = checkQuestionFor($version, 'choice', $index + 1, $test->outline['concepts']['first']);
        checkOptionFor($question, 1, true);
        p5LinkFor($question, $misconception, checkOptionFor($question, 2));
    }

    return $version;
}

function p5CataloguePath(string $curriculumId, array $query = []): string
{
    return '/api/v1/admin/misconceptions?'.http_build_query(['curriculum_id' => $curriculumId, ...$query]);
}

it('counts linked lesson and bank questions and practice sets placed under the current version', function () {
    // Two lesson questions and a concept-anchored refresher question link m1; a question set links m1 and m2.
    p5CatalogueContent($this, ContentKind::Lesson, [$this->m1, $this->m1]);
    p5CatalogueContent($this, ContentKind::Refresher, [$this->m1], 'published', ContentAnchor::Concept);
    p5CatalogueContent($this, ContentKind::QuestionSet, [$this->m1, $this->m2]);
    $practice = p5CatalogueContent($this, ContentKind::Practice, [$this->m1]);
    p5PracticeTargetFor($practice, $this->m1);
    // Drafts and withdrawn versions are never placed, so never counted.
    p5CatalogueContent($this, ContentKind::Lesson, [$this->m2, $this->m2], 'draft');
    p5CatalogueContent($this, ContentKind::QuestionSet, [$this->m2], 'withdrawn');

    actAs($this, $this->reviewer);
    $body = $this->getJson(p5CataloguePath($this->outline['curriculum']->id))
        ->assertOk()
        ->assertExactJsonStructure(['data' => P5_CATALOGUE_STRUCTURE])
        ->json('data');

    expect($body['curriculum_version'])->toBe([
        'id' => $this->outline['version']->id, 'version_number' => 1, 'status' => 'published', 'textbook_edition' => '২০২৭',
    ])
        ->and($body['misconceptions'][0])->toBe([
            'learning_misconception_id' => $this->m1->learning_misconception_id,
            'key' => 'test_times_as_plus',
            'position' => 1,
            'concept' => ['learning_concept_id' => $this->outline['concepts']['first']->id, 'key' => 'test_mathematics_first_idea', 'name' => ['bn' => 'পরীক্ষামূলক ধারণা', 'en' => null]],
            'title' => ['bn' => 'পরীক্ষামূলক ভুল ক', 'en' => null],
            'learner_title' => ['bn' => 'পরীক্ষামূলক অনুশীলন ক', 'en' => null],
            'usage' => ['lesson_questions' => 3, 'bank_questions' => 1, 'practice_sets' => 1],
            'warnings' => [],
        ])
        ->and($body['misconceptions'][1]['usage'])->toBe(['lesson_questions' => 0, 'bank_questions' => 1, 'practice_sets' => 0])
        ->and($body['misconceptions'][1]['warnings'])->toBe(['no_practice_set', 'few_links']);

    $json = json_encode($body);

    foreach (['student', 'enrollment', 'observation', 'attempt', 'answer', 'recurring', 'institute'] as $learnerKey) {
        expect($json)->not->toContain('"'.$learnerKey);
    }
});

it('shows the requested version, else the current one, else the open draft, else none', function () {
    $current = $this->outline['version'];
    p5CatalogueContent($this, ContentKind::Lesson, [$this->m1, $this->m1]);
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer)['version'];
    p5MisconceptionFor($next, $this->outline['concepts']['first'], 'test_times_as_plus', $this->author);
    actAs($this, $this->author);

    // The current version (the new edition), with usage of the lesson placed under it by topic lineage.
    $this->getJson(p5CataloguePath($this->outline['curriculum']->id))->assertOk()
        ->assertJsonPath('data.curriculum_version.id', $next->id)
        ->assertJsonPath('data.misconceptions.0.usage.lesson_questions', 2)
        ->assertJsonCount(1, 'data.misconceptions');

    // A requested older version shows its own catalogue, with usage under the current version.
    $this->getJson(p5CataloguePath($this->outline['curriculum']->id, ['curriculum_version_id' => $current->id]))->assertOk()
        ->assertJsonPath('data.curriculum_version.status', 'superseded')
        ->assertJsonPath('data.misconceptions.*.key', ['test_times_as_plus', 'test_second_mistake'])
        ->assertJsonPath('data.misconceptions.0.usage.lesson_questions', 2);

    // A curriculum with only a draft shows the draft (no usage); one with no version shows none.
    $bangla = curriculumFor($this->author, 'bangla');
    $this->getJson(p5CataloguePath($bangla->id))->assertOk()
        ->assertJsonPath('data.curriculum_version', null)
        ->assertJsonPath('data.misconceptions', []);

    $draft = curriculumVersionFor($bangla, $this->author);
    $concept = learningConceptFor('test_bangla_letters', $this->author, 'bangla');
    versionConceptFor($draft, $concept);
    p5MisconceptionFor($draft, $concept, 'test_letter_mixup', $this->author);

    $this->getJson(p5CataloguePath($bangla->id))->assertOk()
        ->assertJsonPath('data.curriculum_version.id', $draft->id)
        ->assertJsonPath('data.curriculum_version.status', 'draft')
        ->assertJsonPath('data.misconceptions.0.usage', ['lesson_questions' => 0, 'bank_questions' => 0, 'practice_sets' => 0]);

    // A version of another curriculum and an unknown curriculum answer 404.
    $this->getJson(p5CataloguePath($bangla->id, ['curriculum_version_id' => $current->id]))->assertNotFound();
    $this->getJson(p5CataloguePath(newUlid()))->assertNotFound();
});

it('accepts only its query keys and staff who may view the curriculum or content', function () {
    $path = p5CataloguePath($this->outline['curriculum']->id);

    $this->getJson($path)->assertUnauthorized();

    actAs($this, contentStaffUser([], 'nobody@example.com'));
    $this->getJson($path)->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    foreach ([$this->author, $this->reviewer, globalAdmin()] as $viewer) {
        actAs($this, $viewer);
        $this->getJson($path)->assertOk();
    }

    $this->getJson('/api/v1/admin/misconceptions')->assertStatus(422)->assertJsonValidationErrors(['curriculum_id']);
    $this->getJson(p5CataloguePath('not-a-ulid'))->assertStatus(422)->assertJsonValidationErrors(['curriculum_id']);
    $this->getJson(p5CataloguePath($this->outline['curriculum']->id, ['curriculum_version_id' => 'x']))->assertStatus(422)->assertJsonValidationErrors(['curriculum_version_id']);

    foreach (['sort', 'order', 'institute_id', 'student_user_id', 'page'] as $key) {
        $this->getJson(p5CataloguePath($this->outline['curriculum']->id, [$key => '1']))
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonValidationErrors([$key]);
    }
});

it('reads the catalogue in a number of queries that does not grow with contents or misconceptions', function () {
    $queries = function (int $count): int {
        foreach (range(1, $count) as $i) {
            $extra = p5MisconceptionFor($this->outline['version'], $this->outline['concepts']['first'], "test_extra_mistake_{$i}_".DB::table('learning_misconceptions')->count(), $this->author);
            p5CatalogueContent($this, ContentKind::Lesson, [$this->m1, $extra]);
            p5CatalogueContent($this, ContentKind::QuestionSet, [$extra]);
            $practice = p5CatalogueContent($this, ContentKind::Practice, [$extra]);
            p5PracticeTargetFor($practice, $extra);
        }

        actAs($this, $this->reviewer);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(p5CataloguePath($this->outline['curriculum']->id))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($queries(1))->toBe($queries(4));
});
