<?php

/*
| Helpers of the foundation walk tests (Phase 4, slice B6, spec §6.8): the
| worked-example world (C requires B, B requires A, A a Class 2
| foundation concept), each concept with a placed lesson tagged by its own
| questions and C struggling; the walk API calls; the replay invariant;
| and finishing a walk run right or wrong. All text is synthetic.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Learning\Support\RemediationWalker;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

if (! function_exists('p4WalkWorld')) {
    define('P4_WALK_STEP', ['seq', 'concept' => P4_CONCEPT_REF, 'depth', 'outcome', 'occurred_at']);
    define('P4_WALK_BASE', ['id', 'class_subject_id', 'subject' => P4_SUBJECT, 'status', 'resolution', 'root' => P4_CONCEPT_REF, 'stale',
        'path' => ['*' => P4_CONCEPT_REF], 'steps', 'next', 'started_at', 'ended_at']);
    define('P4_WALK_NEXT', ['action', 'concept' => P4_CONCEPT_REF, 'depth', 'attempt', 'open_run_id']);

    /**
     * p4World() with the worked example of §6.8: C (the outline's second
     * concept) requires B (first), B requires A (the Class 2 foundation
     * concept). B's questions are on the world's topic lesson, A's on a
     * concept-anchored lesson, C's on the lesson of the second topic. C is
     * struggling (two failed evidence rounds yesterday).
     *
     * @param  array{a?: int, b?: int, c?: int}  $questions  questions per concept (0: no lesson material)
     * @return array<string, mixed> the world with A, B, C (concept ids) and aVersion, cVersion
     */
    function p4WalkWorld(array $questions = [], string $adminPhone = '01811111111', string $eiin = '012345', string $username = 'sp4learner'): array
    {
        $world = p4World($adminPhone, $eiin, $username);
        $concepts = $world['outline']['concepts'];
        prerequisiteFor($world['curriculumVersion'], $concepts['first'], $concepts['foundation']);

        $a = p4Content($world, ContentKind::Lesson, null, [$concepts['foundation']], [], 'ভিত্তির পাঠ');
        $c = p4Content($world, ContentKind::Lesson, $world['outline']['topics'][1], [$concepts['second']], [], 'দ্বিতীয় পাঠ');
        $world = [...$world, 'A' => $concepts['foundation']->id, 'B' => $concepts['first']->id, 'C' => $concepts['second']->id,
            'aContent' => $a['content'], 'aVersion' => $a['version'], 'cContent' => $c['content'], 'cVersion' => $c['version']];

        p4WalkQuestions($a['version'], $world['A'], $questions['a'] ?? 3);
        p4WalkQuestions($world['version'], $world['B'], $questions['b'] ?? 3);
        p4WalkQuestions($c['version'], $world['C'], $questions['c'] ?? 3);
        p4DueConcept($world, $world['C'], 'struggling');

        return $world;
    }

    function p4WalkQuestions(ContentVersion $version, string $conceptId, int $count, int $from = 1): void
    {
        for ($position = $from; $position < $from + $count; $position++) {
            p4Question($version, 'choice', $position, $conceptId);
        }
    }

    /**
     * A mastery row in the given state for a concept of the world's student,
     * with the evidence row it points at.
     *
     * @param  array<string, mixed>  $world
     */
    function p4MasteryState(array $world, string $conceptId, string $state): void
    {
        $at = now()->subDays(3);
        $run = p4CompletedRun($world, ['outcome' => 'not_yet'], $at);
        $passed = in_array($state, ['provisional', 'mastered'], true);
        $evidence = evidenceFor($run, $conceptId, ['passed' => $passed, 'correct_count' => $passed ? 1 : 0, 'to_state' => $state,
            'local_date' => $at->toDateString(), 'occurred_at' => learningStamp($at)]);
        DB::table('learning_concept_mastery')->where('student_user_id', $world['student']->id)->where('learning_concept_id', $conceptId)->delete();
        DB::table('learning_concept_mastery')->insert([
            'student_user_id' => $world['student']->id, 'learning_concept_id' => $conceptId, 'subject_id' => $run->subject_id, 'state' => $state,
            'consecutive_failed' => $state === 'struggling' ? 2 : ($state === 'learning' ? 1 : 0), 'rounds_passed' => $passed ? 2 : 0, 'rounds_failed' => $passed ? 0 : 2,
            'provisional_on' => $state === 'provisional' ? $at->toDateString() : null, 'mastered_on' => $state === 'mastered' ? $at->toDateString() : null,
            'review_due_on' => $state === 'mastered' ? null : $at->toDateString(),
            'last_evidence_id' => $evidence->id, 'last_evidence_at' => learningStamp($at),
            'created_at' => learningStamp($at), 'updated_at' => learningStamp($at),
        ]);
    }

    /**
     * Withdraws a published content version (as a reviewer's withdraw does).
     */
    function p4WalkWithdraw(array $world, ContentVersion $version): void
    {
        DB::table('content_versions')->where('id', $version->id)->update([
            'status' => ContentVersionStatus::Withdrawn->value, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $world['reviewer']->id, 'superseded_at' => null,
        ]);
    }

    function p4StartWalk(TestCase $test, array $world, string $conceptId, ?string $key = null, ?string $classSubjectId = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, '/class-subjects/'.($classSubjectId ?? $world['classSubject']->id).'/remediations'), [
            'request_key' => $key ?? learningKey(),
            'learning_concept_id' => $conceptId,
        ]);
    }

    function p4ShowWalk(TestCase $test, array $world, string $walkId): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->getJson(p4Path($world, "/remediations/{$walkId}"));
    }

    function p4WalkStep(TestCase $test, array $world, string $walkId, ?string $key = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/remediations/{$walkId}/runs"), ['request_key' => $key ?? learningKey()]);
    }

    function p4LeaveWalk(TestCase $test, array $world, string $walkId, ?string $key = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/remediations/{$walkId}/leave"), ['request_key' => $key ?? learningKey()]);
    }

    /**
     * Finishes a walk run: a probe answers its open round; a learn or
     * relearn run opens round 1 (and round 2 after a failed round 1 when
     * $bothRounds), answering every question right or wrong.
     */
    function p4FinishWalkRun(TestCase $test, array $world, string $runId, bool $right, bool $bothRounds = true): TestResponse
    {
        $run = p4ShowRun($test, $world, $runId)->assertOk()->json('data');
        $wrongs = fn (): array => array_fill(0, 5, $right);

        if ($run['status'] === 'explaining') {
            p4Check($test, $world, $runId, $run['rounds_used'] + 1)->assertOk();
        }

        $response = p4AnswerRound($test, $world, $runId, $wrongs());

        if ($response->json('data.run.status') === 'explaining' && $bothRounds) {
            p4Check($test, $world, $runId, $response->json('data.run.rounds_used') + 1)->assertOk();
            $response = p4AnswerRound($test, $world, $runId, $wrongs());
        }

        return $response;
    }

    /**
     * The replay invariant (§6.8): the stored pointer and probe count equal
     * those of a pure replay of the stored steps.
     */
    function p4AssertPointerReplays(string $walkId): void
    {
        $walk = DB::table('learning_remediations')->where('id', $walkId)->first();
        $steps = DB::table('learning_remediation_steps')->where('learning_remediation_id', $walkId)->orderBy('seq')->get(['outcome', 'learning_concept_id'])->all();
        $state = RemediationWalker::replay(VersionConcepts::load($walk->curriculum_version_id)->graph(), $walk->root_learning_concept_id, $steps);
        $pointer = RemediationWalker::pointer($state);

        if (! in_array($walk->status, ['active', 'resolved'], true)) {
            // A left or stale walk keeps its steps; its pointer is cleared.
            expect($walk->current_action)->toBeNull();

            return;
        }

        expect([$walk->current_action, $walk->current_learning_concept_id, $walk->current_depth === null ? null : (int) $walk->current_depth, $walk->current_attempt === null ? null : (int) $walk->current_attempt])
            ->toBe([$pointer?->action, $pointer?->concept, $pointer?->depth, $pointer?->attempt])
            ->and((int) $walk->probes_used)->toBe($state->probesUsed);

        if ($state->ended) {
            expect($walk->status)->toBe('resolved');
        }
    }

    /**
     * The walk's steps as [outcome, concept id, depth], by seq.
     *
     * @return list<array{0: string, 1: string, 2: int}>
     */
    function p4WalkSteps(string $walkId): array
    {
        return DB::table('learning_remediation_steps')->where('learning_remediation_id', $walkId)->orderBy('seq')->get()
            ->map(fn (object $step): array => [(string) $step->outcome, (string) $step->learning_concept_id, (int) $step->depth])->all();
    }
}
