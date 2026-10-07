<?php

/*
| Check rounds (Phase 4, spec §6.4, §8.2 L8): drawing, the `read`
| completion of a question-less lesson after its minimum reading time
| (with its rewards), the state-idempotent round number and refusals.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\MediaKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday 09:00 in Dhaka, frozen before the world is built: learner instants only move forward (D-170), so
    // the dated travels below must not start from a world stamped on the real clock.
    $this->travelTo('2026-10-07 03:00:00');
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
});

it('draws three questions in position order and prefers the undrawn one in round 2', function () {
    p4Paragraph($this->world['version'], 'simpler_words', 1, 'সহজ কথায়');

    foreach (range(1, 4) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $runId = p4StartLesson($this, $this->world)->assertCreated()->assertJsonPath('data.read_wait_ms', null)->json('data.id');
    $state = p4Check($this, $this->world, $runId, 1)->assertOk();

    expect($state->headers->has('Idempotent-Replayed'))->toBeFalse();
    $state->assertJsonPath('data.status', 'checking')->assertJsonPath('data.rounds_used', 1);
    expect(array_column($state->json('data.round.questions'), 'position'))->toBe([1, 2, 3])
        ->and(DB::table('learning_run_questions')->orderBy('position')->pluck('content_check_question_id')->all())
        ->toBe(DB::table('content_check_questions')->orderBy('position')->limit(3)->pluck('id')->all());

    p4AnswerRound($this, $this->world, $runId, [false, false, false])->assertJsonPath('data.run.status', 'explaining');
    p4Check($this, $this->world, $runId, 1)->assertOk()->assertJsonPath('data.status', 'explaining')->assertJsonPath('data.rounds_used', 1);
    expect(DB::table('learning_run_questions')->where('round_number', 2)->count())->toBe(0);

    p4Check($this, $this->world, $runId, 2)->assertOk()->assertJsonPath('data.round.number', 2);
    $second = DB::table('learning_run_questions')->where('round_number', 2)->pluck('content_check_question_id')->all();
    expect($second)->toContain(DB::table('content_check_questions')->where('position', 4)->value('id'));
});

it('refuses a round that is neither existing nor next, and a second round request while one is open', function () {
    p4Question($this->world['version'], 'choice', 1, $this->concept);
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');

    p4Check($this, $this->world, $runId, 2)->assertStatus(409)->assertJsonPath('code', 'learning_run.invalid_step')->assertJsonPath('status', 'explaining');
    p4Check($this, $this->world, $runId, 1)->assertOk();
    p4Check($this, $this->world, $runId, 2)->assertStatus(409)->assertJsonPath('status', 'checking');
    p4Check($this, $this->world, $runId, 1)->assertOk()->assertJsonPath('data.status', 'checking');
    p4Check($this, $this->world, $runId, 3)->assertStatus(422)->assertJsonValidationErrors('round_number');
});

it('completes a question-less lesson as read only after its minimum reading time, with its rewards', function () {
    $this->travelTo('2026-10-07 04:00:00');
    $start = p4StartLesson($this, $this->world)->assertCreated()->assertJsonPath('data.has_questions', false);
    $runId = $start->json('data.id');
    $wait = $start->json('data.read_wait_ms');

    // One generated slide: 5 s + ⌈code points ÷ 6⌉, at least 6 s.
    expect($wait)->toBeGreaterThanOrEqual(6000)->toBeLessThanOrEqual(60000);

    $this->travelTo(now()->addMilliseconds($wait - 1000));
    p4ShowRun($this, $this->world, $runId)->assertJsonPath('data.read_wait_ms', 1000);
    p4Check($this, $this->world, $runId, 1)->assertStatus(409)->assertJsonPath('code', 'learning_run.invalid_step');
    expect(DB::table('learning_star_events')->count())->toBe(0)
        ->and(DB::table('learning_runs')->value('ended_on'))->toBeNull();

    $this->travelTo(now()->addMilliseconds(1000));
    $done = p4Check($this, $this->world, $runId, 1)->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.outcome', 'read')
        ->assertJsonPath('data.read_wait_ms', null)
        ->assertJsonPath('data.result.rewards.awards', [['reason' => 'lesson_finished', 'amount' => 3]])
        ->assertJsonPath('data.result.rewards.badges.0.key', 'first_lesson')
        ->assertJsonPath('data.result.concepts', []);

    expect($done->json('data.review'))->toBe([])
        ->and(DB::table('learning_runs')->value('ended_on'))->toBe('2026-10-07');

    p4Check($this, $this->world, $runId, 1)->assertOk()->assertJsonPath('data.status', 'completed');
    expect(DB::table('learning_star_events')->count())->toBe(1)->and(DB::table('learning_badge_awards')->count())->toBe(1);
});

it('computes the minimum reading time from the primary deck with a floor per slide and a cap', function () {
    DB::table('content_block_translations')->delete();
    DB::table('content_blocks')->delete();
    $picture = mediaAssetFor($this->world['author'], MediaKind::Image);
    $narration = mediaAssetFor($this->world['author'], MediaKind::Audio);
    slideFor($this->world['version'], $picture, 'primary', 1, ['hold_seconds' => null], ['audio_media_id' => $narration->id, 'audio_media_kind' => 'audio', 'transcript' => 'বর্ণনার লেখা']);

    $this->travelTo('2026-10-07 04:00:00');
    p4StartLesson($this, $this->world)->assertCreated()->assertJsonPath('data.read_wait_ms', 3000);

    slideFor($this->world['version'], $picture, 'primary', 2, ['hold_seconds' => 60]);
    slideFor($this->world['version'], $picture, 'primary', 3, ['hold_seconds' => 60]);
    $second = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    DB::table('content_block_translations')->whereIn('content_block_id', DB::table('content_blocks')->where('content_version_id', $second['version']->id)->pluck('id'))->delete();
    DB::table('content_blocks')->where('content_version_id', $second['version']->id)->delete();
    slideFor($second['version'], $picture, 'primary', 1, ['hold_seconds' => 60]);
    slideFor($second['version'], $picture, 'primary', 2, ['hold_seconds' => 60]);

    p4StartLesson($this, $second)->assertCreated()->assertJsonPath('data.read_wait_ms', 60000);
});
