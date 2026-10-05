<?php

namespace App\Modules\Learning\Console;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\IdentityAccess\Identity\IdentifierNormalizer;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Actions\UpdateInstituteFeature;
use App\Modules\Learning\Actions\AnswerQuestion;
use App\Modules\Learning\Actions\StartCheckRound;
use App\Modules\Learning\Actions\StartLessonRun;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\ItemOrder;
use App\Modules\Learning\Support\LearnerScope;
use App\Modules\Learning\Support\LearnerTime;
use App\Modules\Learning\Support\OptionOrder;
use App\Modules\Learning\Support\RunContent;
use App\Support\Database\DestructiveDatabaseGuard;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * `vth:testing:learning-history` (D-230, spec §10.3): builds a fresh
 * student's multi-day learning history for browser tests through the real
 * learner Actions under Carbon::setTestNow.
 *
 * Options: `--student`, `--institute`, `--class-subject`, `--content`
 * (ULIDs); repeated `--step=<days_ago>:<mode>` with `days_ago` ≥ 1 and
 * strictly decreasing, `mode` = `hit:<learning_misconception_id>`, `clean`
 * or `miss`; optional repeated `--switch-on=<learning|class_insights>:<days_ago>`.
 *
 * Each `--switch-on` runs first: UpdateInstituteFeature switches the feature
 * on at 08:00 Asia/Dhaka of that date, as the fixture Global Admin. Each step
 * runs at 12:00 Asia/Dhaka of its date: StartLessonRun, StartCheckRound
 * round 1, then AnswerQuestion for every drawn question (`hit`: the wrong
 * option or number linked to that misconception when the question has one,
 * else the right answer; `clean`: the right answer; `miss`: a wrong answer
 * that matches no link); a failed round is followed by the next round
 * answered correctly, so every step ends with a completed run.
 *
 * It refuses (exit 1, one line, no ids or names, nothing written) unless
 * APP_ENV is exactly "testing" and the database is a `_test` database that
 * is not `vth_platform`; the options are well formed; the student has no
 * learner rows at or after the first step; the content is a placed lesson
 * with check questions of the class subject; the student has a current
 * enrolment in its session class; every `--switch-on` names a feature
 * without a state row at the institute, at or before the first step; and
 * `learning` is on once the switch-ons ran.
 */
final class TestingLearningHistory extends Command
{
    private const ULID = '/^[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}$/';

    protected $signature = 'vth:testing:learning-history
        {--student= : the student user id}
        {--institute= : the institute id}
        {--class-subject= : the class subject id}
        {--content= : the placed lesson id}
        {--step=* : <days_ago>:<hit:ID|clean|miss>}
        {--switch-on=* : <learning|class_insights>:<days_ago>}';

    protected $description = 'Build a fresh student\'s learning history through the real learner Actions (testing environment only)';

    public function handle(
        LearnerScope $scope,
        InstituteFeatures $features,
        IdentifierNormalizer $normalizer,
        UpdateInstituteFeature $updateFeature,
        StartLessonRun $startLesson,
        StartCheckRound $startRound,
        AnswerQuestion $answer,
    ): int {
        $guard = DestructiveDatabaseGuard::forApplication($this->laravel);

        if ($this->laravel->environment() !== 'testing' || ! $guard->permits() || $guard->resolvedDatabaseName() === 'vth_platform') {
            return $this->refuse('learning history can only be written when APP_ENV=testing and the database name ends in "_test".');
        }

        $studentId = strtolower((string) $this->option('student'));
        $instituteId = strtolower((string) $this->option('institute'));
        $classSubjectId = strtolower((string) $this->option('class-subject'));
        $contentId = strtolower((string) $this->option('content'));

        foreach ([$studentId, $instituteId, $classSubjectId, $contentId] as $id) {
            if (preg_match(self::ULID, $id) !== 1) {
                return $this->refuse('--student, --institute, --class-subject and --content must be ids.');
            }
        }

        $steps = $this->steps();
        $switches = $this->switches();

        if ($steps === null || $steps === []) {
            return $this->refuse('each --step must be <days_ago>:<hit:ID|clean|miss> with days_ago ≥ 1, strictly decreasing.');
        }

        if ($switches === null) {
            return $this->refuse('each --switch-on must be <learning|class_insights>:<days_ago> with days_ago ≥ 1, once per feature.');
        }

        $firstDays = $steps[0]['days'];
        $student = User::query()->find($studentId);
        $classSubject = ClassSubject::query()->whereKey($classSubjectId)->where('institute_id', $instituteId)->first();

        if ($student === null || $classSubject === null) {
            return $this->refuse('the student or the class subject was not found.');
        }

        $today = CarbonImmutable::now((string) config('vth.learning.timezone'))->startOfDay();
        $firstInstant = self::instant($today, $firstDays, 12);
        $profile = DB::table('learning_profiles')->where('student_user_id', $studentId)->value('updated_at');

        if ($profile !== null && LearnerTime::instant($profile)?->greaterThanOrEqualTo($firstInstant)) {
            return $this->refuse('the student already has learning at or after the first step.');
        }

        $current = $scope->currentEnrollment($studentId, $instituteId);

        if ($current === null || $current->session_class_id !== $classSubject->session_class_id) {
            return $this->refuse('the student has no current enrolment in the class subject\'s class.');
        }

        try {
            $placed = $scope->placedLesson($classSubject, $contentId);
        } catch (HttpExceptionInterface) {
            return $this->refuse('the content is not a placed lesson of the class subject.');
        }

        if (! DB::table('content_check_question_concepts')->where('content_version_id', $placed['version']->id)->exists()) {
            return $this->refuse('the lesson has no check questions.');
        }

        foreach ($switches as $switch) {
            if ($switch['days'] < $firstDays) {
                return $this->refuse('a --switch-on must not be later than the first step.');
            }

            if (DB::table('institute_feature_states')->where('institute_id', $instituteId)->where('feature_key', $switch['feature']->value)->exists()) {
                return $this->refuse('a --switch-on feature already has a state at the institute.');
            }
        }

        $learningOn = $features->isEnabled($instituteId, FeatureKey::Learning)
            || in_array(FeatureKey::Learning, array_column($switches, 'feature'), true);

        if (! $learningOn) {
            return $this->refuse('learning is paused for the institute.');
        }

        $admin = $switches === [] ? null : $this->fixtureAdmin($normalizer);

        if ($switches !== [] && $admin === null) {
            return $this->refuse('the fixture Global Admin account is missing; run vth:testing:auth-accounts first.');
        }

        $previousNow = Carbon::getTestNow();

        try {
            usort($switches, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

            foreach ($switches as $switch) {
                Carbon::setTestNow(self::instant($today, $switch['days'], 8));
                $updateFeature->handle($admin, $instituteId, $switch['feature'], true, 0, null);
            }

            foreach ($steps as $step) {
                Carbon::setTestNow(self::instant($today, $step['days'], 12));
                $this->runStep($student, $instituteId, $classSubjectId, $contentId, $step, $startLesson, $startRound, $answer);
            }
        } catch (Throwable) {
            return $this->refuse('a learner Action refused a step; the steps before it were kept.');
        } finally {
            Carbon::setTestNow($previousNow);
        }

        $this->line(count($steps).' learning steps written.');

        return self::SUCCESS;
    }

    /**
     * One step: a new lesson run, round 1 answered by the step's mode, and
     * the following rounds answered correctly until the run is completed.
     *
     * @param  array{days: int, mode: string, misconception: string|null}  $step
     */
    private function runStep(User $student, string $instituteId, string $classSubjectId, string $contentId, array $step, StartLessonRun $startLesson, StartCheckRound $startRound, AnswerQuestion $answer): void
    {
        $run = $startLesson->handle($student, $instituteId, $classSubjectId, $contentId, (string) Str::uuid())['run'];
        $mode = $step['mode'];

        for ($round = 1; $round <= $run->max_rounds; $round++) {
            $run = $startRound->handle($student, $instituteId, $run->id, $round, 'bn')['run'];
            $content = RunContent::load($run, 'bn');
            $drawn = DB::table('learning_run_questions')->where('learning_run_id', $run->id)->where('round_number', $round)->orderBy('position')->get();

            foreach ($drawn as $row) {
                $question = $content->question((string) $row->content_check_question_id) ?? [];
                $answer->handle($student, $instituteId, $run->id, (string) $row->id, self::answer($question, (string) $row->id, $mode, $step['misconception']), (string) Str::uuid(), 'bn');
            }

            $run = LearningRun::query()->findOrFail($run->id);

            if ($run->status->value === 'completed') {
                return;
            }

            $mode = 'clean';
        }
    }

    /**
     * The answer of one drawn question by shown keys.
     *
     * @param  array<string, mixed>  $question
     * @return array{option_key?: int, number?: int, arrangement?: list<int>}
     */
    public static function answer(array $question, string $runQuestionId, string $mode, ?string $misconceptionId): array
    {
        $type = (string) ($question['type'] ?? '');
        $options = array_map(fn (array $option): array => ['id' => (string) $option['id'], 'position' => (int) $option['position']], $question['options'] ?? []);

        if ($type === 'choice' || $type === 'blank') {
            $chosen = null;

            foreach ($question['options'] ?? [] as $option) {
                $linked = $option['learning_misconception_id'] ?? null;

                if ($mode === 'hit' && ! $option['is_correct'] && $linked === $misconceptionId) {
                    $chosen ??= $option;
                }

                if ($mode === 'miss' && ! $option['is_correct'] && $linked === null) {
                    $chosen ??= $option;
                }
            }

            foreach ($question['options'] ?? [] as $option) {
                if ($option['is_correct']) {
                    $chosen ??= $option;
                }
            }

            return ['option_key' => (int) OptionOrder::keyOf($runQuestionId, $options, (string) $chosen['id'])];
        }

        if ($type === 'number') {
            $right = (int) $question['number_answer'];
            $linked = array_map(fn (array $entry): int => (int) $entry['value'], $question['wrong_numbers'] ?? []);

            if ($mode === 'hit') {
                foreach ($question['wrong_numbers'] ?? [] as $entry) {
                    if ($entry['learning_misconception_id'] === $misconceptionId) {
                        return ['number' => (int) $entry['value']];
                    }
                }
            }

            if ($mode === 'miss') {
                $value = $right + 1;

                while (in_array($value, $linked, true)) {
                    $value++;
                }

                return ['number' => $value];
            }

            return ['number' => $right];
        }

        $items = array_map(fn (array $item): array => ['id' => (string) $item['id'], 'position' => (int) $item['position']], $question['items'] ?? []);
        $count = count($items);
        $positions = range(1, max(1, $count));

        if ($mode === 'miss' && $count > 1) {
            $positions = $type === 'order' ? array_reverse($positions) : [...array_slice($positions, 1), $positions[0]];
        }

        return ['arrangement' => ItemOrder::keysOf($runQuestionId, $items, $positions)];
    }

    /**
     * @return list<array{days: int, mode: string, misconception: string|null}>|null
     */
    private function steps(): ?array
    {
        $steps = [];
        $previous = PHP_INT_MAX;

        foreach ((array) $this->option('step') as $raw) {
            if (preg_match('/^([1-9][0-9]{0,3}):(hit:([0-9A-Za-z]{26})|clean|miss)$/', (string) $raw, $match) !== 1) {
                return null;
            }

            $days = (int) $match[1];
            $misconception = isset($match[3]) && $match[3] !== '' ? strtolower($match[3]) : null;

            if ($days >= $previous || ($misconception !== null && preg_match(self::ULID, $misconception) !== 1)) {
                return null;
            }

            $previous = $days;
            $steps[] = ['days' => $days, 'mode' => $misconception !== null ? 'hit' : $match[2], 'misconception' => $misconception];
        }

        return $steps;
    }

    /**
     * @return list<array{feature: FeatureKey, days: int}>|null
     */
    private function switches(): ?array
    {
        $switches = [];

        foreach ((array) $this->option('switch-on') as $raw) {
            if (preg_match('/^(learning|class_insights):([1-9][0-9]{0,3})$/', (string) $raw, $match) !== 1) {
                return null;
            }

            $feature = FeatureKey::from($match[1]);

            if (isset($switches[$feature->value])) {
                return null;
            }

            $switches[$feature->value] = ['feature' => $feature, 'days' => (int) $match[2]];
        }

        return array_values($switches);
    }

    /**
     * The fixture Global Admin of tests/Fixtures/auth-test-accounts.json.
     */
    private function fixtureAdmin(IdentifierNormalizer $normalizer): ?User
    {
        $path = base_path('tests/Fixtures/auth-test-accounts.json');

        if (! is_file($path)) {
            return null;
        }

        $fixture = json_decode((string) file_get_contents($path), true);

        foreach ($fixture['accounts'] ?? [] as $account) {
            if (($account['key'] ?? null) !== 'global_admin') {
                continue;
            }

            foreach ($account['identities'] ?? [] as $identity) {
                $userId = UserIdentity::query()->where('identifier', $normalizer->parse((string) $identity['value'], null)->value)->value('user_id');

                if ($userId !== null) {
                    return User::query()->find($userId);
                }
            }
        }

        return null;
    }

    /**
     * $hour:00 Asia/Dhaka of the date $days before $today (an Asia/Dhaka
     * start of day, read once before any test instant is set).
     */
    private static function instant(CarbonImmutable $today, int $days, int $hour): CarbonImmutable
    {
        return $today->subDays($days)->setTime($hour, 0)->utc();
    }

    private function refuse(string $reason): int
    {
        $this->line('Refused: '.$reason);

        return self::FAILURE;
    }
}
