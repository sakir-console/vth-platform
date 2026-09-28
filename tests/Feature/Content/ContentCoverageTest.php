<?php

/*
| Lesson coverage of a curriculum (Phase 3, spec §5.9 "Coverage", §6.2
| route 16, §7 CurriculumCoverage): for each topic of the current version,
| the lessons placed under it by lineage or whose open version's topic has
| that lineage, with the variants each version fills; published versions
| pinned to an older curriculum version are `outdated`; concept lessons
| are listed under each concept of the current version.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
});

if (! function_exists('coverageVersion')) {
    /**
     * A lesson version with one block in each of the given variants.
     *
     * @param  list<Variant>  $variants
     */
    function coverageVersion(Content $content, CurriculumVersion $pin, string $status, ?CurriculumTopic $topic, array $variants, mixed $author, mixed $reviewer): ContentVersion
    {
        $version = contentVersionFor($content, $pin, $author, $topic, ['status' => $status], $reviewer);

        foreach ($variants as $variant) {
            blockFor($version, BlockType::Heading, $variant);
        }

        return $version;
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @return array<string, array<string, mixed>> lessons of a topic by content id
     */
    function coverageLessonsOfTopic(array $coverage, string $lineageId): array
    {
        foreach ($coverage['topics'] as $topic) {
            if ($topic['lineage_id'] === $lineageId) {
                return array_column($topic['lessons'], null, 'content_id');
            }
        }

        throw new RuntimeException('No such topic.');
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @return array<string, array<string, mixed>> lessons of a concept by content id
     */
    function coverageLessonsOfConcept(array $coverage, string $conceptId): array
    {
        foreach ($coverage['concepts'] as $concept) {
            if ($concept['learning_concept_id'] === $conceptId) {
                return array_column($concept['lessons'], null, 'content_id');
            }
        }

        throw new RuntimeException('No such concept.');
    }
}

it('lists topics × variants for published and open lessons', function () {
    [$first, $second] = $this->outline['topics'];
    $pin = $this->outline['version'];
    $curriculum = $this->outline['curriculum'];

    // Published only, primary and real-life.
    $published = contentFor($curriculum, $this->author);
    $publishedVersion = coverageVersion($published, $pin, 'published', $first, [Variant::Primary, Variant::RealLife], $this->author, $this->reviewer);

    // Published, with a new version in review that adds simpler words.
    $both = contentFor($curriculum, $this->author, ContentAnchor::Topic, ContentKind::Refresher);
    $bothPublished = coverageVersion($both, $pin, 'superseded', $first, [Variant::Primary], $this->author, $this->reviewer);
    $bothLive = coverageVersion($both, $pin, 'published', $first, [Variant::Primary], $this->author, $this->reviewer);
    $bothOpen = coverageVersion($both, $pin, 'in_review', $first, [Variant::Primary, Variant::SimplerWords], $this->author, $this->reviewer);

    // A draft only, under the second topic.
    $draft = contentFor($curriculum, $this->author);
    $draftVersion = coverageVersion($draft, $pin, 'draft', $second, [Variant::Primary, Variant::Drawing], $this->author, $this->reviewer);

    // Never listed: withdrawn, discarded.
    coverageVersion(contentFor($curriculum, $this->author), $pin, 'withdrawn', $second, [Variant::Primary], $this->author, $this->reviewer);
    coverageVersion(contentFor($curriculum, $this->author), $pin, 'discarded', $second, [Variant::Primary], $this->author, $this->reviewer);

    actAs($this, $this->reviewer);
    $coverage = $this->getJson("/api/v1/admin/curricula/{$curriculum->id}/coverage")
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'curriculum' => ['id', 'level', 'subject'],
            'curriculum_version' => ['id', 'version_number', 'textbook_edition'],
            'topics' => ['*' => ['chapter_number', 'chapter_title' => ['bn', 'en'], 'topic_id', 'lineage_id', 'title' => ['bn', 'en'], 'page_start', 'page_end', 'lessons']],
            'concepts' => ['*' => ['learning_concept_id', 'key', 'role', 'name' => ['bn', 'en'], 'lessons']],
        ]])
        ->json('data');

    expect($coverage['curriculum_version'])->toBe(['id' => $pin->id, 'version_number' => 1, 'textbook_edition' => '২০২৭'])
        ->and(array_column($coverage['topics'], 'topic_id'))->toBe([$first->id, $second->id])
        ->and($coverage['topics'][0])->toMatchArray([
            'chapter_number' => 1, 'chapter_title' => ['bn' => 'পরীক্ষামূলক অধ্যায়', 'en' => null],
            'lineage_id' => $first->lineage_id, 'title' => ['bn' => 'পরীক্ষামূলক বিষয়', 'en' => null], 'page_start' => 2, 'page_end' => 10,
        ]);

    $underFirst = coverageLessonsOfTopic($coverage, $first->lineage_id);
    $underSecond = coverageLessonsOfTopic($coverage, $second->lineage_id);

    expect(array_keys($underFirst))->toEqualCanonicalizing([$published->id, $both->id])
        ->and($underFirst[$published->id])->toBe([
            'content_id' => $published->id, 'kind' => 'lesson', 'title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null],
            'published' => ['version_id' => $publishedVersion->id, 'variants' => ['primary', 'real_life'], 'outdated' => false],
            'open' => null,
        ])
        ->and($underFirst[$both->id]['kind'])->toBe('refresher')
        ->and($underFirst[$both->id]['published'])->toBe(['version_id' => $bothLive->id, 'variants' => ['primary'], 'outdated' => false])
        ->and($underFirst[$both->id]['open'])->toBe(['version_id' => $bothOpen->id, 'status' => 'in_review', 'variants' => ['primary', 'simpler_words']])
        ->and(array_keys($underSecond))->toBe([$draft->id])
        ->and($underSecond[$draft->id]['published'])->toBeNull()
        ->and($underSecond[$draft->id]['open'])->toBe(['version_id' => $draftVersion->id, 'status' => 'draft', 'variants' => ['primary', 'drawing']])
        ->and($bothPublished->id)->not->toBe($bothLive->id);
});

it('follows lineage into a republished curriculum and marks old pins outdated', function () {
    [$first, $second] = $this->outline['topics'];
    $pin = $this->outline['version'];
    $curriculum = $this->outline['curriculum'];

    $placed = contentFor($curriculum, $this->author);
    $placedVersion = coverageVersion($placed, $pin, 'published', $first, [Variant::Primary], $this->author, $this->reviewer);
    $gone = contentFor($curriculum, $this->author);
    coverageVersion($gone, $pin, 'published', $second, [Variant::Primary], $this->author, $this->reviewer);
    $openGone = contentFor($curriculum, $this->author);
    coverageVersion($openGone, $pin, 'draft', $second, [Variant::Primary], $this->author, $this->reviewer);

    // The second topic's lineage is not in the new edition.
    $next = republishOutline($curriculum, $this->author, $this->reviewer, [$second->lineage_id]);
    $newFirst = $next['topics'][$first->lineage_id];

    $fresh = contentFor($curriculum, $this->author);
    $freshVersion = coverageVersion($fresh, $next['version'], 'published', $newFirst, [Variant::Primary, Variant::SmallSteps], $this->author, $this->reviewer);

    actAs($this, $this->author);
    $coverage = $this->getJson("/api/v1/admin/curricula/{$curriculum->id}/coverage")->assertOk()->json('data');

    expect($coverage['curriculum_version']['id'])->toBe($next['version']->id)
        ->and($coverage['curriculum_version']['version_number'])->toBe(2)
        ->and(array_column($coverage['topics'], 'topic_id'))->toBe([$newFirst->id]);

    $lessons = coverageLessonsOfTopic($coverage, $first->lineage_id);

    expect(array_keys($lessons))->toEqualCanonicalizing([$placed->id, $fresh->id])
        ->and($lessons[$placed->id]['published'])->toBe(['version_id' => $placedVersion->id, 'variants' => ['primary'], 'outdated' => true])
        ->and($lessons[$fresh->id]['published'])->toBe(['version_id' => $freshVersion->id, 'variants' => ['primary', 'small_steps'], 'outdated' => false]);

    $listed = array_merge(...array_map(fn (array $topic): array => array_column($topic['lessons'], 'content_id'), $coverage['topics']));

    expect($listed)->not->toContain($gone->id)
        ->and($listed)->not->toContain($openGone->id);
});

it('lists concept lessons under each concept of the current version', function () {
    $pin = $this->outline['version'];
    $curriculum = $this->outline['curriculum'];
    $concepts = $this->outline['concepts'];

    $published = contentFor($curriculum, $this->author, ContentAnchor::Concept);
    $publishedVersion = coverageVersion($published, $pin, 'published', null, [Variant::Primary], $this->author, $this->reviewer);
    contentConceptFor($publishedVersion, $concepts['foundation']);
    contentConceptFor($publishedVersion, $concepts['second']);

    $open = contentFor($curriculum, $this->author, ContentAnchor::Concept, ContentKind::Refresher);
    $openVersion = coverageVersion($open, $pin, 'draft', null, [Variant::Primary], $this->author, $this->reviewer);
    contentConceptFor($openVersion, $concepts['foundation']);

    $withdrawn = contentFor($curriculum, $this->author, ContentAnchor::Concept);
    $withdrawnVersion = coverageVersion($withdrawn, $pin, 'withdrawn', null, [Variant::Primary], $this->author, $this->reviewer);
    contentConceptFor($withdrawnVersion, $concepts['first']);

    // A topic lesson with concepts is never listed under a concept.
    $topicLesson = contentFor($curriculum, $this->author);
    $topicVersion = coverageVersion($topicLesson, $pin, 'published', $this->outline['topics'][0], [Variant::Primary], $this->author, $this->reviewer);
    contentConceptFor($topicVersion, $concepts['first']);

    actAs($this, $this->reviewer);
    $coverage = $this->getJson("/api/v1/admin/curricula/{$curriculum->id}/coverage")->assertOk()->json('data');

    expect(array_column($coverage['concepts'], 'key'))->toBe(['test_mathematics_first_idea', 'test_mathematics_second_idea', 'test_mathematics_counting'])
        ->and($coverage['concepts'][2])->toMatchArray(['role' => 'foundation', 'name' => ['bn' => 'পরীক্ষামূলক ধারণা', 'en' => null]])
        ->and(coverageLessonsOfConcept($coverage, $concepts['first']->id))->toBe([])
        // ... it is listed under its topic instead (the concept column means concept-anchored lessons).
        ->and(array_keys(coverageLessonsOfTopic($coverage, $this->outline['topics'][0]->lineage_id)))->toBe([$topicLesson->id]);

    $foundation = coverageLessonsOfConcept($coverage, $concepts['foundation']->id);
    $second = coverageLessonsOfConcept($coverage, $concepts['second']->id);

    expect(array_keys($foundation))->toEqualCanonicalizing([$published->id, $open->id])
        ->and($foundation[$published->id]['published'])->toBe(['version_id' => $publishedVersion->id, 'variants' => ['primary'], 'outdated' => false])
        ->and($foundation[$open->id])->toMatchArray(['kind' => 'refresher', 'published' => null, 'open' => ['version_id' => $openVersion->id, 'status' => 'draft', 'variants' => ['primary']]])
        ->and(array_keys($second))->toBe([$published->id]);

    // After a republish without the foundation concept, it is no longer listed.
    republishOutline($curriculum, $this->author, $this->reviewer, [], [$concepts['foundation']->id]);
    $coverage = $this->getJson("/api/v1/admin/curricula/{$curriculum->id}/coverage")->assertOk()->json('data');

    expect(array_column($coverage['concepts'], 'learning_concept_id'))->not->toContain($concepts['foundation']->id)
        ->and(coverageLessonsOfConcept($coverage, $concepts['second']->id)[$published->id]['published']['outdated'])->toBeTrue();
});

it('answers an empty coverage for a curriculum without a published version', function () {
    $english = curriculumFor($this->author, 'english');
    curriculumVersionFor($english, $this->author);

    actAs($this, $this->reviewer);
    $this->getJson("/api/v1/admin/curricula/{$english->id}/coverage")
        ->assertOk()
        ->assertJsonPath('data.curriculum.id', $english->id)
        ->assertJsonPath('data.curriculum_version', null)
        ->assertJsonPath('data.topics', [])
        ->assertJsonPath('data.concepts', []);

    $this->getJson('/api/v1/admin/curricula/'.newUlid().'/coverage')->assertNotFound();
});

it('lets a Global Admin view the coverage', function () {
    actAs($this, globalAdmin());
    $this->getJson("/api/v1/admin/curricula/{$this->outline['curriculum']->id}/coverage")->assertOk();
});

it('refuses a guest', function () {
    $this->getJson("/api/v1/admin/curricula/{$this->outline['curriculum']->id}/coverage")
        ->assertUnauthorized();
});

it('reads the coverage in a number of queries that does not grow with the lessons', function () {
    $queries = function (int $lessons): int {
        foreach (range(1, $lessons) as $i) {
            coverageVersion(contentFor($this->outline['curriculum'], $this->author), $this->outline['version'], 'published', $this->outline['topics'][0], [Variant::Primary], $this->author, $this->reviewer);
            coverageVersion(contentFor($this->outline['curriculum'], $this->author), $this->outline['version'], 'draft', $this->outline['topics'][1], [Variant::Primary, Variant::Drawing], $this->author, $this->reviewer);
        }

        actAs($this, $this->reviewer);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/admin/curricula/{$this->outline['curriculum']->id}/coverage")->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($queries(1))->toBe($queries(5));
});
