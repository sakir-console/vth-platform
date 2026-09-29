<?php

namespace App\Modules\Content;

use App\Modules\Content\Console\CheckLottieMedia;
use App\Modules\Content\Console\CleanContentMedia;
use App\Modules\Content\Support\CurriculumUsageReport;
use App\Modules\Curriculum\Contracts\ReportsCurriculumUsage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Lessons and refreshers anchored to curricula, their structured blocks in
 * five explanation variants, the private media library, the four-eyes
 * review with emergency withdrawal, and the read-only institute library
 * (Phase 3). Registered after CurriculumServiceProvider.
 */
final class ContentServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function register(): void
    {
        $this->app->tag([CurriculumUsageReport::class], ReportsCurriculumUsage::TAG);
    }

    public function boot(): void
    {
        // Paragraph spans render back to back, so the global TrimStrings must
        // keep the space at the edge of a span; BlockSchema cleans the text
        // itself (§5.6) and keeps one space between two spans.
        TrimStrings::except(['variants.*.translations.*.spans.*.text']);

        RateLimiter::for('content-media-uploads', fn (Request $request) => Limit::perHour((int) config('vth.content.media.uploads_per_hour'))
            ->by('content-media-uploads:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('content-media-streams', fn (Request $request) => Limit::perMinute((int) config('vth.content.media.streams_per_minute'))
            ->by('content-media-streams:'.$request->user()?->getAuthIdentifier()));

        if (! $this->app->routesAreCached()) {
            // Global patterns are copied into a route when it is defined, so they
            // come first; `curriculum` is registered again for the coverage route.
            foreach (['content', 'contentVersion', 'mediaAsset', 'curriculum'] as $parameter) {
                Route::pattern($parameter, self::ULID);
            }

            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(__DIR__.'/routes/api_v1.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CleanContentMedia::class, CheckLottieMedia::class]);
        }
    }
}
