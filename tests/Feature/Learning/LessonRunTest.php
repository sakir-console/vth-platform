<?php

/*
| Lesson runs (Phase 4, spec §6.1–§6.3, §8.2 L4, L6, §9.1 LearningRun):
| start, resume, expire and replace; the exact shape; help after the
| variants were asked for; decks per variant source.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P4_RUN_STATE_KEYS = [
    'id', 'kind', 'mode', 'status', 'outcome', 'closed_reason', 'class_subject_id', 'subject', 'content_id', 'title', 'lang',
    'focus_concept', 'focus_misconception', 'remediation_id', 'content_withdrawn', 'available_variants', 'current_variant', 'variants_seen', 'next_variant',
    'all_variants_seen', 'help', 'has_questions', 'read_wait_ms', 'rounds_used', 'max_rounds', 'round', 'result', 'review',
    'review_withheld', 'started_at', 'last_activity_at', 'ended_at',
];

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
});

it('starts a lesson run explaining its primary variant, with the exact LearningRun shape', function () {
    p4Question($this->world['version'], 'choice', 1, $this->concept);

    $response = p4StartLesson($this, $this->world)->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertHeader('Pragma', 'no-cache');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    expect(array_keys($response->json('data')))->toEqualCanonicalizing([...P4_RUN_STATE_KEYS, 'lesson']);
    $response->assertJsonPath('data.kind', 'lesson')
        ->assertJsonPath('data.mode', 'full')
        ->assertJsonPath('data.status', 'explaining')
        ->assertJsonPath('data.current_variant', 'primary')
        ->assertJsonPath('data.variants_seen', ['primary'])
        ->assertJsonPath('data.available_variants', ['primary'])
        ->assertJsonPath('data.next_variant', 'primary')
        ->assertJsonPath('data.help', null)
        ->assertJsonPath('data.has_questions', true)
        ->assertJsonPath('data.read_wait_ms', null)
        ->assertJsonPath('data.max_rounds', 2)
        ->assertJsonPath('data.round', null)
        ->assertJsonPath('data.review', [])
        ->assertJsonPath('data.lesson.document_sha256', null)
        ->assertJsonPath('data.lesson.variants.0.variant', 'primary')
        ->assertJsonPath('data.lesson.variants.0.deck.source', 'blocks');

    $row = DB::table('learning_runs')->where('id', $response->json('data.id'))->first();
    expect($row->open_target)->toBe('lesson:'.$this->world['content']->id)
        ->and($row->variants_seen_mask)->toBe(1)
        ->and($row->started_on)->not->toBeNull();
});

it('resumes the open usable run of the same lesson and replays a retried start key', function () {
    $key = learningKey();
    $first = p4StartLesson($this, $this->world, null, $key)->assertCreated()->json('data.id');

    p4StartLesson($this, $this->world)->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $first);
    p4StartLesson($this, $this->world, null, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $first);

    expect(DB::table('learning_runs')->count())->toBe(1);
});

it('expires an idle open run when the lesson is started again, and shows it expired meanwhile', function () {
    $first = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');

    $this->travel(25)->hours();

    p4ShowRun($this, $this->world, $first)->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonPath('data.closed_reason', 'idle');
    $second = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');

    expect($second)->not->toBe($first);
    $row = DB::table('learning_runs')->where('id', $first)->first();
    expect($row->status)->toBe('expired')->and($row->closed_reason)->toBe('idle')->and($row->ended_on)->not->toBeNull();
});

it('expires an open review run left in an earlier class instead of hitting the open-run unique', function () {
    p4Question($this->world['version'], 'choice', 1, $this->concept);
    p4DueConcept($this->world, $this->concept);
    $old = learningRunFor($this->world, [
        'kind' => 'review', 'mode' => 'check_only', 'status' => 'checking', 'current_variant' => null, 'variants_seen_mask' => 0,
        'focus_learning_concept_id' => $this->concept, 'max_rounds' => 1, 'round_number' => 0,
    ]);
    $world = p4NewClass($this->world);

    p4StartReview($this, $world, $this->concept)->assertCreated()->assertJsonPath('data.mode', 'check_only');

    $row = DB::table('learning_runs')->where('id', $old->id)->first();
    expect($row->status)->toBe('expired')->and($row->closed_reason)->toBe('enrollment_changed');
});

it('answers 404 for a lesson that is not placed and for another student\'s run', function () {
    $other = contentFor($this->world['curriculum'], $this->world['author']);
    p4StartLesson($this, $this->world, $other->id)->assertNotFound();

    $run = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $second = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    p4ShowRun($this, $second, $run)->assertNotFound();
});

it('offers help only after every alternative was asked for', function () {
    foreach (['simpler_words', 'drawing', 'real_life'] as $index => $variant) {
        p4Paragraph($this->world['version'], $variant, $index + 2, 'বিকল্প '.$variant);
    }

    $run = p4StartLesson($this, $this->world)->assertCreated();
    $run->assertJsonPath('data.help', null)->assertJsonPath('data.all_variants_seen', false);
    $id = $run->json('data.id');

    p4Confuse($this, $this->world, $id, 'primary')->assertOk()->assertJsonPath('data.run.help', null);
    p4Confuse($this, $this->world, $id, 'simpler_words')->assertOk()->assertJsonPath('data.run.help', null);
    p4Confuse($this, $this->world, $id, 'drawing')->assertOk()
        ->assertJsonPath('data.run.all_variants_seen', true)
        ->assertJsonPath('data.run.help', ['kind' => 'ask_adult']);
});

it('gives a primary-only lesson help only after one tap', function () {
    $id = p4StartLesson($this, $this->world)->assertCreated()->assertJsonPath('data.help', null)->json('data.id');

    p4Confuse($this, $this->world, $id, 'primary')->assertOk()
        ->assertJsonPath('data.variant.variant', 'primary')
        ->assertJsonPath('data.run.help', ['kind' => 'ask_adult']);
});

it('delivers each variant with its own deck source', function () {
    $picture = mediaAssetFor($this->world['author'], MediaKind::Image);
    $this->world['version']->forceFill(['status' => ContentVersionStatus::Superseded, 'superseded_at' => now()])->save();
    $slides = contentVersionFor($this->world['content'], $this->world['curriculumVersion'], $this->world['author'], $this->world['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $this->world['reviewer']);
    contentConceptFor($slides, $this->world['outline']['concepts']['first']);
    slideFor($slides, $picture, 'primary', 1);
    p4Paragraph($slides, 'simpler_words', 1, 'সহজ কথায়');

    $id = p4StartLesson($this, $this->world)->assertCreated()
        ->assertJsonPath('data.lesson.variants.0.deck.source', 'slides')
        ->assertJsonPath('data.lesson.variants.0.blocks', [])
        ->json('data.id');

    $confused = p4Confuse($this, $this->world, $id, 'primary')->assertOk()
        ->assertJsonPath('data.variant.variant', 'simpler_words')
        ->assertJsonPath('data.variant.deck.source', 'blocks');

    expect($confused->json('data.variant.deck.slides.0.visual'))->toBeNull();
    p4ShowRun($this, $this->world, $id)->assertOk()->assertJsonCount(2, 'data.lesson.variants');
    expect(p4ShowRun($this, $this->world, $id)->json('data.lesson.variants.0.deck.slides.0.visual.url'))
        ->toContain('/learning/runs/'.$id.'/media/'.$picture->id);
});
