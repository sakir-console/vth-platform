<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

it('schedules token pruning, login-history pruning, document cleanup and content media cleanup', function () {
    Artisan::call('schedule:list');

    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event) => [(string) $event->command => $event]);

    $find = fn (string $needle): ?Event => $events->first(fn (Event $event, string $command) => str_contains($command, $needle));

    expect($find('sanctum:prune-expired --hours=24')?->expression)->toBe('0 0 * * *')
        ->and($find('model:prune')?->expression)->toBe('0 0 * * *')
        ->and((string) $find('model:prune')?->command)->toContain('LoginHistory')
        ->and($find('vth:institute-documents:clean')?->expression)->toBe('0 * * * *')
        ->and($find('vth:content-media:clean')?->expression)->toBe('0 * * * *');

    foreach (['sanctum:prune-expired', 'model:prune', 'vth:institute-documents:clean', 'vth:content-media:clean'] as $command) {
        expect($find($command)?->withoutOverlapping)->toBeTrue();
    }
});

it('does not serve private storage through Laravel\'s local-disk routes', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse()
        ->and(Route::has('storage.institute_documents'))->toBeFalse()
        ->and(config('filesystems.disks.institute_documents'))->not->toHaveKey('url')
        ->and(config('filesystems.disks.institute_documents.visibility'))->toBe('private');

    $this->get('/storage/institute-documents/anything')->assertNotFound()->assertDontSee('<div id="app"></div>', false);
    expect($this->put('/storage/anything?upload=1')->status())->toBeIn([404, 405]);
});

it('keeps content media private and never serves it by URL', function () {
    expect(Route::has('storage.content_media'))->toBeFalse()
        ->and(config('filesystems.disks.content_media'))->not->toHaveKey('url')
        ->and(config('filesystems.disks.content_media.visibility'))->toBe('private')
        ->and(config('filesystems.disks.content_media.serve'))->toBeFalse()
        ->and(config('filesystems.disks.content_media.links'))->toBe('skip')
        ->and(config('vth.content.media.disk'))->toBe('content_media');

    $this->get('/storage/content-media/x')->assertNotFound()->assertDontSee('<div id="app"></div>', false);
    $this->get('/storage/content-media/image/01jabcdefghjkmnpqrstvwxyz0')->assertNotFound();
});
