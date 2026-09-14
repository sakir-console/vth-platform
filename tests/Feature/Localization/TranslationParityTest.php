<?php

use App\Support\Api\ApiErrorCode;
use Illuminate\Support\Arr;

/**
 * @return list<string>
 */
function translationKeys(string $locale): array
{
    $keys = [];

    foreach (glob(lang_path("{$locale}/*.php")) as $file) {
        $group = basename($file, '.php');

        foreach (array_keys(Arr::dot(require $file)) as $key) {
            $keys[] = "{$group}.{$key}";
        }
    }

    sort($keys);

    return $keys;
}

it('ships backend translations for every supported locale', function () {
    $locales = array_keys(config('vth.locales'));

    expect($locales)->toBe(['bn', 'en']);

    foreach ($locales as $locale) {
        expect(is_dir(lang_path($locale)))->toBeTrue("lang/{$locale} is missing");
    }
});

it('keeps Bangla and English backend translation keys in parity', function () {
    $bangla = translationKeys('bn');
    $english = translationKeys('en');

    expect(array_values(array_diff($english, $bangla)))->toBe([], 'Keys missing from lang/bn')
        ->and(array_values(array_diff($bangla, $english)))->toBe([], 'Keys missing from lang/en');
});

it('has a translated message for every API error code', function (ApiErrorCode $code, string $locale) {
    expect(trans()->hasForLocale($code->messageKey(), $locale))->toBeTrue();
})->with(ApiErrorCode::cases())->with(['bn', 'en']);

it('uses Bangla as the default and fallback locale', function () {
    expect(config('app.locale'))->toBe('bn')
        ->and(config('app.fallback_locale'))->toBe('bn')
        ->and(config('vth.default_locale'))->toBe('bn')
        ->and(array_key_first(config('vth.locales')))->toBe('bn');
});
