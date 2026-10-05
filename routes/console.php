<?php

use App\Modules\IdentityAccess\Models\LoginHistory;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled maintenance
|--------------------------------------------------------------------------
|
| Runs only when the server's scheduler calls `php artisan schedule:run`
| every minute (see docs/architecture.md → Scheduled maintenance).
|
*/

// Sanctum tokens that expired more than 24 hours ago.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily()->withoutOverlapping();

// Sign-in history older than the retention period (180 days by default).
Schedule::command('model:prune', ['--model' => [LoginHistory::class]])->daily()->withoutOverlapping();

// Abandoned document uploads, unreferenced files and files of old withdrawn drafts.
Schedule::command('vth:institute-documents:clean')->hourly()->withoutOverlapping();

// Abandoned content media uploads and unreferenced content media files (Phase 3).
Schedule::command('vth:content-media:clean')->hourly()->withoutOverlapping();

// Owner decision O-12: a child's learning and assessment history at an institute,
// erased one year after the child left it (docs/database-safety.md → Learner-data retention).
Schedule::command('vth:learning:erase-departed')->daily()->withoutOverlapping();
