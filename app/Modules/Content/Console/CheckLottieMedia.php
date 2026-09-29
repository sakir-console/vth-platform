<?php

namespace App\Modules\Content\Console;

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Media\LottieLimits;
use App\Modules\Content\Media\StoredLottieCheck;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Console\Command;

/**
 * Report-only check of every stored Lottie medium against the current
 * validator (spec §5.9, D-188): lists each one that fails, with its id,
 * label and reason, and exits 1 when it lists any. It changes no row and no
 * file and is never scheduled; a failing medium is refused at the next
 * save or publish that references it.
 */
final class CheckLottieMedia extends Command
{
    protected $signature = 'vth:content-media:check-lottie';

    protected $description = 'List stored Lottie animations that fail the current Lottie rules (report only)';

    public function handle(): int
    {
        $limits = LottieLimits::fromConfig();
        $failed = [];

        MediaAsset::query()
            ->where('kind', MediaKind::Lottie->value)
            ->where('status', MediaStatus::Stored->value)
            ->orderBy('id')
            ->chunk(100, function ($assets) use ($limits, &$failed): void {
                foreach ($assets as $asset) {
                    $reason = StoredLottieCheck::reason($asset, $limits);

                    if ($reason !== null) {
                        $failed[] = [$asset->id, $asset->label, $reason];
                    }
                }
            });

        if ($failed === []) {
            $this->components->info('Every stored Lottie animation passes the current rules.');

            return self::SUCCESS;
        }

        $this->table(['id', 'label', 'reason'], $failed);
        $this->components->error(sprintf('%d stored Lottie animation(s) fail the current rules.', count($failed)));

        return self::FAILURE;
    }
}
