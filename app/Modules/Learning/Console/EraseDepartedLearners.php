<?php

namespace App\Modules\Learning\Console;

use App\Modules\Learning\Erasure\EraseInstituteHistory;
use App\Modules\Learning\Erasure\ErasureResult;
use App\Modules\Learning\Erasure\LearnerDeparture;
use Illuminate\Console\Command;
use Throwable;

/**
 * `vth:learning:erase-departed` (owner decision O-12): erases the learning
 * and assessment history a child left at an institute one year
 * (`vth.retention.learner_history_months`) after the child left it. The
 * rules, the order and the provisional decisions are in
 * App\Modules\Learning\Erasure\EraseInstituteHistory and
 * docs/database-safety.md → Learner-data retention.
 *
 * Scheduled daily without overlapping (routes/console.php). Idempotent: a
 * finished erasure leaves nothing in scope, so a second run erases and
 * audits nothing. `--dry-run` counts what is due and writes nothing (no
 * delete, no audit row). The output carries counts only, never ids or
 * names. One child's failure does not stop the others; the command then
 * exits 1, and the next run continues where it stopped.
 */
final class EraseDepartedLearners extends Command
{
    protected $signature = 'vth:learning:erase-departed
        {--dry-run : count what is due and erase nothing}';

    protected $description = 'Erase the learning and assessment history of children who left an institute more than a year ago';

    public function handle(LearnerDeparture $departure, EraseInstituteHistory $erase): int
    {
        $now = now()->toImmutable();
        $cutoff = LearnerDeparture::cutoff($now);
        $due = $departure->due($now);
        $dryRun = (bool) $this->option('dry-run');
        $totals = array_fill_keys([...EraseInstituteHistory::LEARNER_ORDER, ...EraseInstituteHistory::PAPER_ORDER], 0);
        $outcomes = [ErasureResult::COMPLETE => 0, ErasureResult::INTERRUPTED => 0, ErasureResult::FAILED => 0];
        $profiles = 0;

        foreach ($due as $learner) {
            try {
                $result = $dryRun ? $erase->dryRun($learner) : $erase->handle($learner, $cutoff);
            } catch (Throwable $exception) {
                report($exception);
                $outcomes[ErasureResult::FAILED]++;

                continue;
            }

            foreach ($result->erased as $table => $count) {
                $totals[$table] += $count;
            }

            $profiles += $result->profileRemoved ? 1 : 0;

            if (! $dryRun) {
                $outcomes[$result->outcome]++;
            }
        }

        $this->line(sprintf($dryRun ? 'Dry run: %d departed child-institute pairs are due; nothing was erased.' : 'Processed %d departed child-institute pairs due for erasure.', count($due)));

        foreach ($totals as $table => $count) {
            $this->components->twoColumnDetail($table, (string) $count);
        }

        if (! $dryRun) {
            $this->components->twoColumnDetail('learning_profiles', (string) $profiles);

            foreach ($outcomes as $outcome => $count) {
                $this->components->twoColumnDetail($outcome, (string) $count);
            }
        }

        return $outcomes[ErasureResult::FAILED] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
