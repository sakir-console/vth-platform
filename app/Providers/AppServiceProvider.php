<?php

namespace App\Providers;

use App\Support\Database\DestructiveDatabaseGuard;
use App\Support\Localization\LocalizedDigitsTranslator;
use App\Support\Localization\LocalizedDigitsValidator;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Numeric placeholders in Bangla messages use Bengali digits.
        $this->app->extend('translator', function (Translator $translator): LocalizedDigitsTranslator {
            $localized = new LocalizedDigitsTranslator($translator->getLoader(), $translator->getLocale());
            $localized->setFallback($translator->getFallback());

            return $localized;
        });

        $this->app->resolving('validator', function (Factory $factory): void {
            $factory->resolver(fn ($translator, array $data, array $rules, array $messages, array $attributes) => new LocalizedDigitsValidator($translator, $data, $rules, $messages, $attributes));
        });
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
