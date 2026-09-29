<?php

/*
| Versions changing under a learner (Phase 4, spec §7.6, §8.1, D-159): a
| withdrawal (also of a superseded pinned version), no text of a withdrawn
| version in any later body (a value scan, replays included), unplacement
| by a withdrawn newer version or a new curriculum version, and a
| curriculum publish ending a walk under an open probe run.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentCheckQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Paragraph($this->world['version'], 'simpler_words', 1, 'সহজ কথায় আলাদা লেখা');
    p4Question($this->world['version'], 'choice', 1, $this->concept);
    p4Question($this->world['version'], 'number', 2, $this->concept);
    p4Question($this->world['version'], 'match', 3, $this->concept);
});

function p4Withdraw(array $world, $version): void
{
    DB::table('content_versions')->where('id', $version->id)->update([
        'status' => ContentVersionStatus::Withdrawn->value, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $world['reviewer']->id, 'superseded_at' => null,
    ]);
}

/**
 * Every text of a version (blocks, questions, options, items), both languages.
 *
 * @return list<string>
 */
function p4VersionTexts(string $versionId): array
{
    $texts = [];

    foreach (DB::table('content_block_translations as t')->join('content_blocks as b', 'b.id', '=', 't.content_block_id')->where('b.content_version_id', $versionId)->pluck('t.body') as $body) {
        $decoded = (array) json_decode((string) $body, true);
        array_walk_recursive($decoded, function (mixed $value) use (&$texts): void {
            if (is_string($value) && mb_strlen($value) > 3) {
                $texts[] = $value;
            }
        });
    }

    $questions = DB::table('content_check_questions')->where('content_version_id', $versionId)->pluck('id');
    $rows = [
        ...DB::table('content_check_question_translations')->whereIn('content_check_question_id', $questions)->get(['prompt', 'explanation', 'hint'])->all(),
        ...DB::table('content_check_option_translations as t')->join('content_check_options as o', 'o.id', '=', 't.content_check_option_id')->whereIn('o.content_check_question_id', $questions)->get(['t.text', 't.feedback'])->all(),
        ...DB::table('content_check_item_translations as t')->join('content_check_items as i', 'i.id', '=', 't.content_check_item_id')->whereIn('i.content_check_question_id', $questions)->get(['t.text', 't.match_text', 't.feedback'])->all(),
    ];

    foreach ($rows as $row) {
        foreach ((array) $row as $value) {
            if (is_string($value) && $value !== '') {
                $texts[] = $value;
            }
        }
    }

    return array_values(array_unique($texts));
}

function p4ExpectNoText(array $body, array $texts): void
{
    $json = json_encode($body, JSON_UNESCAPED_UNICODE);

    foreach ($texts as $text) {
        expect(str_contains($json, $text))->toBeFalse('Found withdrawn text: '.$text);
    }
}

it('refuses the next write after a withdrawal, also of a superseded pinned version', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    p4Withdraw($this->world, $this->world['version']);

    p4Check($this, $this->world, $runId, 1)->assertStatus(409)->assertJsonPath('code', 'learning_run.unavailable')->assertJsonPath('reason', 'content_withdrawn');

    // A pinned superseded version withdrawn (D-173) while its content stays placed through the newer version.
    $second = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    p4Question($second['version'], 'choice', 1, $this->concept);
    $run = p4StartLesson($this, $second)->assertCreated()->json('data.id');
    $second['version']->forceFill(['status' => ContentVersionStatus::Superseded, 'superseded_at' => now()])->save();
    $newer = contentVersionFor($second['content'], $second['curriculumVersion'], $second['author'], $second['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $second['reviewer']);
    contentConceptFor($newer, $second['outline']['concepts']['first']);
    p4Check($this, $second, $run, 1)->assertOk();

    p4Withdraw($second, $second['version']);
    $question = p4ShowRun($this, $second, $run)->assertOk()->assertJsonPath('data.status', 'expired')->json('data.round');
    expect($question)->toBeNull();
    p4Answer($this, $second, $run, DB::table('learning_run_questions')->where('learning_run_id', $run)->value('id'), ['option_key' => 1])
        ->assertStatus(409)->assertJsonPath('reason', 'content_withdrawn');
});

it('sends no text of a withdrawn version after completion, not even in replays, and keeps the rewards', function () {
    $runId = p4OpenRound($this, $this->world);
    $confusionKey = learningKey();
    p4Confuse($this, $this->world, $runId, 'primary', $confusionKey)->assertOk();
    $questions = p4ShowRun($this, $this->world, $runId)->json('data.round.questions');
    $keys = [];
    $answers = [];

    foreach ($questions as $index => $question) {
        $keys[$index] = learningKey();
        $answers[$index] = p4AnswerFor($question, $index !== 0);
        p4Answer($this, $this->world, $runId, $question['id'], $answers[$index], $keys[$index])->assertOk();
    }

    $rewards = p4ShowRun($this, $this->world, $runId)->assertJsonPath('data.status', 'completed')->json('data.result.rewards');
    $texts = p4VersionTexts($this->world['version']->id);
    expect($texts)->not->toBeEmpty();

    p4Withdraw($this->world, $this->world['version']);

    $show = p4ShowRun($this, $this->world, $runId)->assertOk()
        ->assertJsonPath('data.content_withdrawn', true)
        ->assertJsonPath('data.lesson', null)
        ->assertJsonPath('data.round', null)
        ->assertJsonPath('data.review', [])
        ->assertJsonPath('data.title', '')
        ->assertJsonPath('data.available_variants', [])
        ->assertJsonPath('data.variants_seen', [])
        ->assertJsonPath('data.current_variant', null)
        ->assertJsonPath('data.next_variant', null)
        ->assertJsonPath('data.help', null)
        ->assertJsonPath('data.result.rewards', $rewards);
    p4ExpectNoText($show->json(), $texts);

    $confusion = p4Confuse($this, $this->world, $runId, 'primary', $confusionKey)->assertOk()->assertJsonPath('data.variant', null);
    p4ExpectNoText($confusion->json(), $texts);

    $wrong = p4Answer($this, $this->world, $runId, $questions[0]['id'], $answers[0], $keys[0])->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.question.prompt', '')
        ->assertJsonPath('data.question.options', [])
        ->assertJsonPath('data.question.answer.feedback', null)
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.variant', null);
    p4ExpectNoText($wrong->json(), $texts);
    $last = p4Answer($this, $this->world, $runId, $questions[2]['id'], $answers[2], $keys[2])->assertOk();
    p4ExpectNoText($last->json(), $texts);
    expect($last->json('data.run.result.rewards'))->toBe($rewards);
});

it('makes a run unplaced when a newer version of its content is withdrawn', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $this->world['version']->forceFill(['status' => ContentVersionStatus::Superseded, 'superseded_at' => now()])->save();
    $newer = contentVersionFor($this->world['content'], $this->world['curriculumVersion'], $this->world['author'], $this->world['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $this->world['reviewer']);
    contentConceptFor($newer, $this->world['outline']['concepts']['first']);

    p4ShowRun($this, $this->world, $runId)->assertJsonPath('data.status', 'explaining');
    p4Withdraw($this->world, $newer);

    p4ShowRun($this, $this->world, $runId)->assertJsonPath('data.status', 'expired')->assertJsonPath('data.closed_reason', 'content_unplaced');
    p4Check($this, $this->world, $runId, 1)->assertStatus(409)->assertJsonPath('reason', 'content_unplaced');
});

it('makes a run unplaced when a new curriculum version drops its topic', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    republishOutline($this->world['curriculum'], $this->world['author'], $this->world['reviewer'], [$this->world['outline']['topics'][0]->lineage_id]);

    p4Confuse($this, $this->world, $runId, 'primary')->assertStatus(409)->assertJsonPath('reason', 'content_unplaced');
});

it('ends a walk as superseded when a curriculum publish lands under an open probe run, and appends no step', function () {
    $walk = remediationFor($this->world);
    $probe = learningRunFor($this->world, [
        'kind' => 'probe', 'mode' => 'check_only', 'status' => 'checking', 'current_variant' => null, 'variants_seen_mask' => 0,
        'focus_learning_concept_id' => $this->concept, 'learning_remediation_id' => $walk->id, 'max_rounds' => 1, 'round_number' => 1,
    ]);
    $question = ContentCheckQuestion::query()->where('content_version_id', $this->world['version']->id)->where('type', 'choice')->firstOrFail();
    $drawn = runQuestionFor($probe, $question);

    republishOutline($this->world['curriculum'], $this->world['author'], $this->world['reviewer']);

    p4Answer($this, $this->world, $probe->id, $drawn->id, ['option_key' => 1])->assertStatus(409)
        ->assertJsonPath('code', 'learning_run.unavailable')->assertJsonPath('reason', 'remediation_ended');

    $row = DB::table('learning_remediations')->where('id', $walk->id)->first();
    expect($row->status)->toBe('superseded')->and($row->resolution)->toBe('curriculum_changed')
        ->and(DB::table('learning_runs')->where('id', $probe->id)->value('closed_reason'))->toBe('remediation_ended')
        ->and(DB::table('learning_remediation_steps')->count())->toBe(0)
        ->and(DB::table('learning_responses')->count())->toBe(0);
});
