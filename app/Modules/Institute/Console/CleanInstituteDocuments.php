<?php

namespace App\Modules\Institute\Console;

use App\Modules\Institute\Actions\CleanApplicationDocuments;
use Illuminate\Console\Command;

final class CleanInstituteDocuments extends Command
{
    protected $signature = 'vth:institute-documents:clean';

    protected $description = 'Remove abandoned uploads, expired files of withdrawn drafts and unreferenced institute document files';

    public function handle(CleanApplicationDocuments $clean): int
    {
        $result = $clean->handle();

        $this->components->info(sprintf(
            'Removed %d abandoned uploads, %d files of withdrawn drafts and %d unreferenced files.',
            $result['abandoned_uploads'],
            $result['withdrawn_drafts'],
            $result['orphan_files'],
        ));

        return self::SUCCESS;
    }
}
