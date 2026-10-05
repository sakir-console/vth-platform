<?php

/*
| The misconception catalogue of a curriculum version (Phase 5, spec §5.1,
| D-201): the optional `misconceptions` list of the document PUT, its
| validation, the per-subject registry reused by key, absent = unchanged,
| positions, submit problems (Bangla texts, English all-or-nothing),
| four-eyes review with the frozen hash, the copy into a new draft, the
| VersionMisconception shape, the outline and the language resolution.
*/

require_once __DIR__.'/../../Helpers/Curriculum.php';

use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\LearningMisconception;
use App\Modules\Curriculum\Support\CurriculumDocumentHash;
use App\Modules\Curriculum\Support\CurriculumOutline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
});

/**
 * The sample document with a catalogue: two misconceptions of
 * multiplication and one of division.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function p5CatalogueDocument(int $version, array $overrides = []): array
{
    return sampleDocument($version, [
        'misconceptions' => [
            misconceptionInput('test_times_as_plus', 'test_multiplication'),
            misconceptionInput('test_times_order', 'test_multiplication'),
            misconceptionInput('test_remainder_dropped', 'test_division'),
        ],
        ...$overrides,
    ]);
}

/**
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function p5SavedCatalogue(object $test, string $versionId, array $document): array
{
    return saveVia($test, $versionId, $document)->assertOk()->json('data');
}

it('saves the catalogue in list order with registry keys, concepts and texts', function () {
    $draft = draftVia($this, $this->author);
    $saved = p5SavedCatalogue($this, $draft['id'], p5CatalogueDocument($draft['version']));
    $concepts = array_column($saved['concepts'], 'learning_concept_id', 'key');
    $registry = LearningMisconception::query()->where('subject_id', subjectId('mathematics'))->pluck('id', 'key');

    expect($registry)->toHaveCount(3)
        ->and(array_column($saved['misconceptions'], 'key'))->toBe(['test_times_as_plus', 'test_times_order', 'test_remainder_dropped'])
        ->and(array_column($saved['misconceptions'], 'position'))->toBe([1, 2, 3])
        ->and(array_keys($saved['misconceptions'][0]))->toBe(['learning_misconception_id', 'key', 'concept', 'position', 'title', 'learner_title', 'teacher_tip', 'guardian_tip'])
        ->and($saved['misconceptions'][0])->toBe([
            'learning_misconception_id' => $registry['test_times_as_plus'],
            'key' => 'test_times_as_plus',
            'concept' => 'test_multiplication',
            'position' => 1,
            'title' => ['bn' => 'পরীক্ষামূলক ভুল test_times_as_plus', 'en' => null],
            'learner_title' => ['bn' => 'পরীক্ষামূলক অনুশীলন test_times_as_plus', 'en' => null],
            'teacher_tip' => ['bn' => 'পরীক্ষামূলক শিক্ষক পরামর্শ', 'en' => null],
            'guardian_tip' => ['bn' => 'পরীক্ষামূলক বাড়ির কাজ', 'en' => null],
        ])
        ->and(DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $draft['id'])->orderBy('position')->pluck('learning_concept_id')->all())
        ->toBe([$concepts['test_multiplication'], $concepts['test_multiplication'], $concepts['test_division']])
        ->and(DB::table('curriculum_misconception_translations')->count())->toBe(3)
        ->and($saved['problems'])->toBe([]);

    // Reordered and one removed: positions follow the list, texts are rewritten.
    $document = [...documentFrom($saved), 'misconceptions' => [
        misconceptionInput('test_remainder_dropped', 'test_division', ['teacher_tip' => ['bn' => null, 'en' => null]]),
        misconceptionInput('test_times_as_plus', 'test_multiplication'),
    ]];
    $again = p5SavedCatalogue($this, $draft['id'], $document);

    expect(array_column($again['misconceptions'], 'key'))->toBe(['test_remainder_dropped', 'test_times_as_plus'])
        ->and(array_column($again['misconceptions'], 'position'))->toBe([1, 2])
        ->and($again['misconceptions'][0]['learning_misconception_id'])->toBe($registry['test_remainder_dropped'])
        ->and($again['misconceptions'][0]['teacher_tip'])->toBe(['bn' => null, 'en' => null])
        ->and(DB::table('curriculum_version_misconceptions')->count())->toBe(2)
        ->and(LearningMisconception::query()->count())->toBe(3);

    // An empty list removes the catalogue; the registry keeps its keys.
    $none = p5SavedCatalogue($this, $draft['id'], [...documentFrom($again), 'misconceptions' => []]);

    expect($none['misconceptions'])->toBe([])
        ->and(DB::table('curriculum_version_misconceptions')->count())->toBe(0)
        ->and(DB::table('curriculum_misconception_translations')->count())->toBe(0)
        ->and(LearningMisconception::query()->count())->toBe(3);
});

it('keeps the catalogue when the key is absent and drops the misconceptions of a removed concept', function () {
    $draft = draftVia($this, $this->author);
    $saved = p5SavedCatalogue($this, $draft['id'], p5CatalogueDocument($draft['version']));

    $unchanged = p5SavedCatalogue($this, $draft['id'], documentFrom($saved));

    expect($unchanged['misconceptions'])->toBe($saved['misconceptions']);

    $document = documentFrom($unchanged);
    $document['concepts'] = array_values(array_filter($document['concepts'], fn (array $concept): bool => $concept['key'] !== 'test_multiplication'));
    $document['chapters'][0]['topics'][0]['concepts'] = [['key' => 'test_times_tables', 'relation' => 'practises']];
    $document['prerequisites'] = [];
    $trimmed = p5SavedCatalogue($this, $draft['id'], $document);

    expect(array_column($trimmed['misconceptions'], 'key'))->toBe(['test_remainder_dropped'])
        ->and($trimmed['misconceptions'][0]['position'])->toBe(1)
        ->and($trimmed['misconceptions'][0]['title'])->toBe($saved['misconceptions'][2]['title']);
});

it('reuses the registry across versions and copies the catalogue into a new draft', function () {
    $published = publishedVia($this, $this->author, $this->reviewer, p5CatalogueDocument(1));
    $registry = LearningMisconception::query()->pluck('id', 'key');

    actAs($this, $this->author);
    $draft = $this->postJson("/api/v1/admin/curricula/{$published['curriculum']['id']}/versions", [
        'textbook_edition' => '২০২৮', 'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত', 'en' => null],
    ])->assertCreated()->json('data');

    expect($draft['misconceptions'])->toBe($published['misconceptions'])
        ->and(DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $draft['id'])->pluck('id')->intersect(
            DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $published['id'])->pluck('id'),
        ))->toBeEmpty()
        ->and(DB::table('curriculum_misconception_translations')->count())->toBe(6);

    $document = [...documentFrom($draft), 'misconceptions' => [
        ...misconceptionsFrom($draft),
        misconceptionInput('test_division_as_minus', 'test_division'),
    ]];
    $saved = p5SavedCatalogue($this, $draft['id'], $document);
    $after = LearningMisconception::query()->pluck('id', 'key');

    expect($after)->toHaveCount(4)
        ->and($after['test_times_as_plus'])->toBe($registry['test_times_as_plus'])
        ->and(array_column($saved['misconceptions'], 'learning_misconception_id'))->toBe([
            $registry['test_times_as_plus'], $registry['test_times_order'], $registry['test_remainder_dropped'], $after['test_division_as_minus'],
        ])
        // The published catalogue is untouched.
        ->and($this->getJson("/api/v1/admin/curriculum-versions/{$published['id']}")->assertOk()->json('data.misconceptions'))->toBe($published['misconceptions']);
});

it('reviews the catalogue under four eyes and freezes it with the document hash', function () {
    $inReview = inReviewVia($this, $this->author, p5CatalogueDocument(1));
    $version = CurriculumVersion::query()->findOrFail($inReview['id']);

    expect($inReview['misconceptions'])->toHaveCount(3)
        ->and($inReview['document_sha256'])->toBe(CurriculumDocumentHash::forVersion($version))
        ->and(CurriculumDocumentHash::document(['curriculum_id' => $version->curriculum_id, 'version_number' => 1, 'textbook_edition' => '২০২৭', 'section_term' => 'chapter', 'page_count' => 120, ...CurriculumOutline::load($version)]))
        ->toHaveKey('misconceptions');

    saveVia($this, $inReview['id'], [...documentFrom($inReview), 'misconceptions' => []])
        ->assertStatus(409)
        ->assertJsonPath('code', 'curriculum_version.invalid_transition');

    // The author may not publish their own version.
    $this->postJson("/api/v1/admin/curriculum-versions/{$inReview['id']}/publish", ['version' => $inReview['version']])->assertForbidden();

    actAs($this, $this->reviewer);
    $published = $this->postJson("/api/v1/admin/curriculum-versions/{$inReview['id']}/publish", ['version' => $inReview['version']])->assertOk()->json('data');

    expect($published['status'])->toBe('published')
        ->and($published['misconceptions'])->toBe($inReview['misconceptions'])
        ->and($published['document_sha256'])->toBe($inReview['document_sha256']);
});

it('reports missing Bangla texts and English all-or-nothing as problems', function () {
    $draft = draftVia($this, $this->author);
    $document = p5CatalogueDocument($draft['version'], ['misconceptions' => [
        misconceptionInput('test_times_as_plus', 'test_multiplication', ['guardian_tip' => ['bn' => null, 'en' => null]]),
        misconceptionInput('test_times_order', 'test_multiplication', ['teacher_tip' => ['bn' => null, 'en' => null]]),
        misconceptionInput('test_remainder_dropped', 'test_division', ['learner_title' => ['bn' => '  ', 'en' => null]]),
    ]]);
    $saved = p5SavedCatalogue($this, $draft['id'], $document);
    $ids = array_column($saved['misconceptions'], 'learning_misconception_id', 'key');

    expect($saved['problems'])->toBe([
        ['code' => 'misconception_texts_missing', 'learning_misconception_id' => $ids['test_times_as_plus'], 'locale' => 'bn'],
        ['code' => 'misconception_texts_missing', 'learning_misconception_id' => $ids['test_remainder_dropped'], 'locale' => 'bn'],
    ]);

    $this->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/submit", ['version' => $saved['version']])
        ->assertStatus(422)
        ->assertJsonPath('problems.0.code', 'misconception_texts_missing');

    // One English text anywhere requires the English title, learner title and guardian tip of every misconception.
    $english = fn (string $text): array => ['bn' => 'পরীক্ষামূলক লেখা', 'en' => $text];
    $complete = [
        misconceptionInput('test_times_as_plus', 'test_multiplication', ['title' => $english('Adds instead'), 'learner_title' => $english('Times is not plus'), 'guardian_tip' => $english('Count groups at home.')]),
        misconceptionInput('test_times_order', 'test_multiplication', ['title' => $english('Order'), 'learner_title' => $english('Order of factors')]),
    ];
    $mixed = p5SavedCatalogue($this, $draft['id'], [...documentFrom($saved), 'misconceptions' => $complete]);
    $ids = array_column($mixed['misconceptions'], 'learning_misconception_id', 'key');
    $english = array_values(array_filter($mixed['problems'], fn (array $problem): bool => $problem['code'] === 'english_incomplete' && isset($problem['learning_misconception_id'])));

    expect($english)->toBe([['code' => 'english_incomplete', 'learning_misconception_id' => $ids['test_times_order']]])
        ->and(array_column($mixed['problems'], 'code'))->not->toContain('misconception_texts_missing');
});

it('validates the catalogue at its paths', function (callable $change, string $path, ?string $message) {
    $draft = draftVia($this, $this->author);
    $document = p5CatalogueDocument($draft['version']);
    $change($document);

    $response = saveVia($this, $draft['id'], $document)->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors([$path]);

    if ($message !== null) {
        expect($response->json('errors')[$path][0])->toBe(__($message, ['max' => 6]));
    }

    expect(DB::table('curriculum_version_misconceptions')->count())->toBe(0);
})->with([
    'a key format' => [fn (array &$d) => $d['misconceptions'][0]['key'] = 'Bad-Key', 'misconceptions.0.key', null],
    'a short key' => [fn (array &$d) => $d['misconceptions'][0]['key'] = 'ab', 'misconceptions.0.key', null],
    'a key twice' => [fn (array &$d) => $d['misconceptions'][1]['key'] = 'test_times_as_plus', 'misconceptions.1.key', null],
    'an unknown concept' => [fn (array &$d) => $d['misconceptions'][2]['concept'] = 'test_fractions', 'misconceptions.2.concept', 'curriculum.validation.unknown_concept'],
    'a missing concept' => [function (array &$d) {
        unset($d['misconceptions'][0]['concept']);
    }, 'misconceptions.0.concept', null],
    'seven under one concept' => [function (array &$d) {
        $d['misconceptions'] = array_map(fn (int $i): array => misconceptionInput("test_times_mistake_{$i}", 'test_multiplication'), range(1, 7));
    }, 'misconceptions.6.concept', 'curriculum.validation.misconceptions_per_concept'],
    'a missing text map' => [function (array &$d) {
        unset($d['misconceptions'][0]['learner_title']);
    }, 'misconceptions.0.learner_title', null],
    'an unknown language' => [fn (array &$d) => $d['misconceptions'][0]['title'] = ['bn' => 'ক', 'fr' => 'x'], 'misconceptions.0.title', null],
    'a long title' => [fn (array &$d) => $d['misconceptions'][0]['title']['bn'] = str_repeat('ক', 121), 'misconceptions.0.title.bn', null],
    'a long learner title' => [fn (array &$d) => $d['misconceptions'][0]['learner_title']['en'] = str_repeat('a', 81), 'misconceptions.0.learner_title.en', null],
    'a long teacher tip' => [fn (array &$d) => $d['misconceptions'][0]['teacher_tip']['bn'] = str_repeat('ক', 401), 'misconceptions.0.teacher_tip.bn', null],
    'a long guardian tip' => [fn (array &$d) => $d['misconceptions'][0]['guardian_tip']['bn'] = str_repeat('ক', 241), 'misconceptions.0.guardian_tip.bn', null],
    'a registry id sent' => [fn (array &$d) => $d['misconceptions'][0]['learning_misconception_id'] = newUlid(), 'misconceptions.0.learning_misconception_id', null],
    'a position sent' => [fn (array &$d) => $d['misconceptions'][0]['position'] = 1, 'misconceptions.0.position', null],
    'a row id sent' => [fn (array &$d) => $d['misconceptions'][0]['id'] = newUlid(), 'misconceptions.0.id', null],
    'not a list' => [fn (array &$d) => $d['misconceptions'] = 'none', 'misconceptions', null],
]);

it('cleans texts before their length rule and refuses a catalogue above 150 before any rule runs', function () {
    $draft = draftVia($this, $this->author);
    $padded = '  '.str_repeat('ক', 120).'  ';
    $saved = p5SavedCatalogue($this, $draft['id'], p5CatalogueDocument($draft['version'], ['misconceptions' => [
        misconceptionInput('test_times_as_plus', 'test_multiplication', ['title' => ['bn' => $padded, 'en' => '   ']]),
    ]]));

    expect($saved['misconceptions'][0]['title'])->toBe(['bn' => str_repeat('ক', 120), 'en' => null]);

    $many = array_map(fn (int $i): array => ['key' => "test_many_{$i}"], range(1, 151));

    saveVia($this, $draft['id'], [...sampleDocument($saved['version']), 'misconceptions' => $many])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['misconceptions'])
        ->assertJsonMissingValidationErrors(['misconceptions.0.concept']);
});

it('loads the catalogue into the outline and resolves English only when it is complete', function () {
    $english = fn (string $text): array => ['bn' => 'পরীক্ষামূলক লেখা', 'en' => $text];
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version'], [
        'textbook_title' => $english('Test mathematics'),
        'misconceptions' => [misconceptionInput('test_times_as_plus', 'test_multiplication', [
            'title' => $english('Adds instead'), 'learner_title' => $english('Times is not plus'), 'guardian_tip' => ['bn' => 'বাড়িতে গুনুন', 'en' => null],
        ])],
    ]);
    $document['chapters'][0]['title'] = $english('Chapter 4');
    $document['chapters'][0]['topics'][0]['title'] = $english('Topic 1');
    $document['chapters'][0]['topics'][1]['title'] = $english('Topic 2');
    $document['concepts'] = array_map(fn (array $concept): array => [...$concept, 'name' => $english($concept['key'])], $document['concepts']);
    $saved = p5SavedCatalogue($this, $draft['id'], $document);
    $outline = CurriculumOutline::load(CurriculumVersion::query()->findOrFail($draft['id']));

    expect($outline['misconceptions'])->toHaveCount(1)
        ->and($outline['misconceptions'][0])->toMatchArray(['key' => 'test_times_as_plus', 'concept' => 'test_multiplication', 'position' => 1])
        ->and(LocaleResolver::curriculumCompleteInEnglish($outline))->toBeFalse()
        ->and(LocaleResolver::curriculum($outline, 'en')['locale'])->toBe('bn')
        ->and(array_column($saved['problems'], 'code'))->toBe(['english_incomplete']);

    $document['version'] = $saved['version'];
    $document['misconceptions'][0]['guardian_tip'] = $english('Count groups at home.');
    p5SavedCatalogue($this, $draft['id'], $document);
    $outline = CurriculumOutline::load(CurriculumVersion::query()->findOrFail($draft['id']));

    expect(LocaleResolver::curriculumCompleteInEnglish($outline))->toBeTrue()
        ->and(LocaleResolver::curriculum($outline, 'en')['locale'])->toBe('en');
});
