<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerLocks;
use App\Modules\Learning\Support\RunContent;
use App\Modules\Learning\Support\RunGuard;
use App\Modules\Learning\Support\RunTransitions;
use App\Modules\Learning\Support\VariantSequence;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * L7, "I didn't understand" (D-160, D-192, spec §6.3). After W0 and the run
 * in scope (locked, with its walk): a key replay (the same variant and block
 * → the stored transition; anything else → 422 learning.key_reused);
 * usability (a stale walk is ended and committed first); the run must be
 * explaining, or checking in a `full` run (409 invalid_step otherwise); the
 * tap must come from the variant shown (a stale tap → 409 invalid_step);
 * a named block must be in that variant (422). It records an append-only
 * `learner` confusion and moves the run to the next non-empty variant
 * (VariantSequence); the status, the open round and its answers are
 * untouched. Confusions never change mastery.
 */
final class RecordConfusion
{
    public function __construct(
        private readonly LearnerLocks $locks,
        private readonly RunGuard $guard,
    ) {}

    /**
     * @return array{run: LearningRun, to_variant: string, replayed: bool, now: CarbonImmutable, enrollment: StudentEnrollment}
     */
    public function handle(User $student, string $instituteId, string $runId, string $fromVariant, ?string $blockLineageId, string $requestKey, string $locale): array
    {
        return $this->locks->write($student, $instituteId, function (CarbonImmutable $now, StudentEnrollment $current) use ($student, $instituteId, $runId, $fromVariant, $blockLineageId, $requestKey, $locale): mixed {
            $run = $this->guard->lock($student->id, $instituteId, $current, $runId);
            $result = fn (LearningRun $run, string $to, bool $replayed): array => ['run' => $run, 'to_variant' => $to, 'replayed' => $replayed, 'now' => $now, 'enrollment' => $current];

            $stored = DB::table('learning_confusions')->where('learning_run_id', $run->id)->where('request_key', $requestKey)->first();

            if ($stored !== null) {
                if ($stored->from_variant !== $fromVariant || $stored->block_lineage_id !== $blockLineageId) {
                    throw new RefusedRequest(ApiErrorCode::LearningKeyReused, 422);
                }

                return $result($run, (string) $stored->to_variant, true);
            }

            $refusal = $this->guard->usability($run, $current, $now);

            if ($refusal !== null) {
                return $refusal;
            }

            $status = $run->status->value;
            $full = $run->mode->value === 'full';

            if (! $full || ! in_array($status, ['explaining', 'checking'], true) || $run->current_variant?->value !== $fromVariant) {
                throw RunGuard::invalidStep($run);
            }

            $content = RunContent::load($run, $locale);

            if ($blockLineageId !== null && ! in_array($blockLineageId, $content->blockLineages($fromVariant), true)) {
                throw ValidationException::withMessages(['block_lineage_id' => [(string) __('learning.validation.block_not_in_variant')]]);
            }

            $next = VariantSequence::next($content->available(), $fromVariant);

            DB::table('learning_confusions')->insert([
                'id' => strtolower((string) Str::ulid()),
                'learning_run_id' => $run->id,
                'student_user_id' => $run->student_user_id,
                'content_version_id' => $run->content_version_id,
                'trigger_kind' => 'learner',
                'from_variant' => $fromVariant,
                'to_variant' => $next,
                'block_lineage_id' => $blockLineageId,
                'request_key' => $requestKey,
                'occurred_at' => LearnerClock::stamp($now),
            ]);

            RunTransitions::touch($run->id, $now, [
                'current_variant' => $next,
                'variants_seen_mask' => $run->variants_seen_mask | VariantSequence::bit($next),
                'explain_again_count' => $run->explain_again_count + 1,
            ]);

            return $result(LearningRun::query()->findOrFail($run->id), $next, false);
        });
    }
}
