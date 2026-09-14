<?php

use App\Support\Web\VisualFixtures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
});

it('serves every login visual fixture in the testing environment', function (string $state) {
    $this->get("/__visual/login/{$state}")
        ->assertOk()
        ->assertSee('<meta name="vth-visual-fixtures" content="enabled">', false)
        ->assertSee('<meta name="robots" content="noindex">', false);

    expect(DB::getConnections())->toBeEmpty();
})->with(VisualFixtures::LOGIN_STATES);

it('rejects unknown fixture states with a real 404', function () {
    $this->get('/__visual/login/verified')->assertNotFound();
});

it('does not expose the fixture marker outside local and testing', function () {
    app()->detectEnvironment(fn () => 'staging');

    $this->get('/login')->assertOk()->assertDontSee('vth-visual-fixtures', false);
});

it('answers 404 from the fixture middleware in any other environment', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    $this->get('/__visual/login/otp')
        ->assertNotFound()
        ->assertDontSee('vth-visual-fixtures', false)
        ->assertSee(e(trans('web.meta.notFound.title', [], 'bn')), false);
})->with(['production', 'staging']);

describe('in an application booted for production', function () {
    beforeEach(function () {
        $this->previousAppEnv = getenv('APP_ENV');

        $_SERVER['APP_ENV'] = 'production';
        $_ENV['APP_ENV'] = 'production';
        putenv('APP_ENV=production');

        $this->refreshApplication();
        $this->withoutVite();
    });

    afterEach(function () {
        $previous = $this->previousAppEnv === false ? 'testing' : $this->previousAppEnv;

        $_SERVER['APP_ENV'] = $previous;
        $_ENV['APP_ENV'] = $previous;
        putenv("APP_ENV={$previous}");
    });

    it('boots as production', function () {
        expect(app()->environment())->toBe('production');
    });

    it('does not register the fixture route at all', function () {
        expect(Route::has('visual.login'))->toBeFalse();
    });

    it('returns 404 for every fixture address', function (string $state) {
        $this->get("/__visual/login/{$state}")
            ->assertNotFound()
            ->assertDontSee('vth-visual-fixtures', false);
    })->with(VisualFixtures::LOGIN_STATES);
});
