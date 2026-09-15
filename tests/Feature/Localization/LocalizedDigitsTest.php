<?php

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;

it('renders numeric validation placeholders with Bengali digits in Bangla', function () {
    App::setLocale('bn');

    $message = Validator::make(['name' => 'ab'], ['name' => 'min:3'])->errors()->first('name');

    expect($message)->toContain('৩')->not->toContain('3');
});

it('keeps Latin digits in English', function () {
    App::setLocale('en');

    $message = Validator::make(['name' => 'ab'], ['name' => 'min:3'])->errors()->first('name');

    expect($message)->toContain('3');
});

it('leaves non-numeric replacements untouched', function () {
    App::setLocale('bn');

    expect(__('auth.throttle', ['seconds' => 'abc']))->toContain('abc')
        ->and(__('auth.throttle', ['seconds' => 45]))->toContain('৪৫');
});
