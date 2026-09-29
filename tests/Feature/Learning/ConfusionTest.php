<?php

/*
| "I didn't understand" (Phase 4, spec §6.3, §8.2 L7, D-160, D-192): the
| order over block and slide variants with cycling, stale taps, the block
| lineage rule, the trigger kinds, and taps while checking.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\MediaKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
});

it('moves through block and slide variants in the fixed order and cycles past primary', function () {
    slideFor($this->world['version'], mediaAssetFor($this->world['author'], MediaKind::Image), 'simpler_words', 1);
    p4Paragraph($this->world['version'], 'drawing', 1, 'ছবির ব্যাখ্যা');
    p4Paragraph($this->world['version'], 'small_steps', 1, 'ছোট ধাপ');
    $runId = p4StartLesson($this, $this->world)->assertCreated()
        ->assertJsonPath('data.available_variants', ['primary', 'simpler_words', 'drawing', 'small_steps'])
        ->json('data.id');

    $expected = [['primary', 'simpler_words', 'slides'], ['simpler_words', 'drawing', 'blocks'], ['drawing', 'small_steps', 'blocks'], ['small_steps', 'simpler_words', 'slides']];

    foreach ($expected as [$from, $to, $source]) {
        p4Confuse($this, $this->world, $runId, $from)->assertOk()
            ->assertHeader('Idempotent-Replayed', 'false')
            ->assertJsonPath('data.variant.variant', $to)
            ->assertJsonPath('data.variant.deck.source', $source)
            ->assertJsonPath('data.run.current_variant', $to)
            ->assertJsonPath('data.run.status', 'explaining');
    }

    $rows = DB::table('learning_confusions')->orderBy('occurred_at')->get();
    expect($rows)->toHaveCount(4)
        ->and($rows->pluck('trigger_kind')->unique()->all())->toBe(['learner'])
        ->and($rows->every(fn (object $row): bool => $row->request_key !== null))->toBeTrue();
    expect(DB::table('learning_runs')->value('explain_again_count'))->toBe(4)
        ->and(DB::table('learning_runs')->value('variants_seen_mask'))->toBe(1 | 2 | 4 | 16);
    p4ShowRun($this, $this->world, $runId)->assertJsonPath('data.variants_seen', ['primary', 'simpler_words', 'drawing', 'small_steps'])
        ->assertJsonCount(4, 'data.lesson.variants');
});

it('refuses a stale tap and a block that is not in the variant shown', function () {
    $primaryBlock = DB::table('content_blocks')->where('content_version_id', $this->world['version']->id)->value('lineage_id');
    $other = p4Paragraph($this->world['version'], 'simpler_words', 1, 'সহজ কথায়');
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');

    p4Confuse($this, $this->world, $runId, 'simpler_words')->assertStatus(409)
        ->assertJsonPath('code', 'learning_run.invalid_step')
        ->assertJsonPath('current_variant', 'primary');
    p4Confuse($this, $this->world, $runId, 'primary', null, $other)->assertStatus(422)
        ->assertJsonPath('errors.block_lineage_id.0', __('learning.validation.block_not_in_variant'));
    p4Confuse($this, $this->world, $runId, 'teaching')->assertStatus(422)->assertJsonValidationErrors('from_variant');
    p4Confuse($this, $this->world, $runId, 'primary', null, $primaryBlock)->assertOk();

    expect(DB::table('learning_confusions')->value('block_lineage_id'))->toBe($primaryBlock);
});

it('accepts a tap while checking a full run without touching the round, and re-explains after it on a failed round', function () {
    foreach (['simpler_words', 'drawing'] as $index => $variant) {
        p4Paragraph($this->world['version'], $variant, 1, 'বিকল্প '.$index);
    }
    foreach (range(1, 3) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $runId = p4OpenRound($this, $this->world);
    $first = p4ShowRun($this, $this->world, $runId)->json('data.round.questions.0');
    p4Answer($this, $this->world, $runId, $first['id'], p4AnswerFor($first, false))->assertOk();

    p4Confuse($this, $this->world, $runId, 'primary')->assertOk()
        ->assertJsonPath('data.run.status', 'checking')
        ->assertJsonPath('data.run.current_variant', 'simpler_words')
        ->assertJsonPath('data.variant.variant', 'simpler_words')
        ->assertJsonPath('data.run.round.number', 1)
        ->assertJsonPath('data.run.round.questions.0.answer.correct', false);

    $last = p4AnswerRound($this, $this->world, $runId, [false, false, false]);
    $last->assertJsonPath('data.run.status', 'explaining')->assertJsonPath('data.run.current_variant', 'drawing');

    $kinds = DB::table('learning_confusions')->orderBy('occurred_at')->pluck('trigger_kind')->all();
    expect($kinds)->toBe(['learner', 'check_round']);
});

it('refuses a tap on a check-only run', function () {
    p4Question($this->world['version'], 'choice', 1, $this->concept);
    p4Question($this->world['version'], 'choice', 2, $this->concept);
    p4DueConcept($this->world, $this->concept);

    $runId = p4StartReview($this, $this->world, $this->concept)->assertCreated()->assertJsonPath('data.mode', 'check_only')->json('data.id');

    p4Confuse($this, $this->world, $runId, 'primary')->assertStatus(409)->assertJsonPath('code', 'learning_run.invalid_step')
        ->assertJsonPath('current_variant', null);
});
