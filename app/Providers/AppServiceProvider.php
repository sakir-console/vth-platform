<?php

namespace App\Providers;

use App\Support\Database\DestructiveDatabaseGuard;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->guardDestructiveDatabaseOperations();

        Model::shouldBeStrict(! $this->app->isProduction());
    }

    private function guardDestructiveDatabaseOperations(): void
    {
        $guard = DestructiveDatabaseGuard::forApplication($this->app);

        $guard->apply();

        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $guard->handleCommandStarting($event));
    }
}
