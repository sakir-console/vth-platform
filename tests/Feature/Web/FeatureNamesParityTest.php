<?php

use App\Modules\Institute\Access\FeatureKey;

/*
 * Every feature the API can report or refuse with must have a visible name
 * and description in both languages; otherwise the Global Admin features card
 * and paused-feature notices show the raw key.
 */
it('names and describes every institute feature in Bangla and English', function (string $locale) {
    $messages = json_decode(
        (string) file_get_contents(resource_path("js/i18n/locales/{$locale}/features.json")),
        true,
        flags: JSON_THROW_ON_ERROR,
    )['features'];

    foreach (FeatureKey::cases() as $feature) {
        expect($messages['names'][$feature->value] ?? null)->toBeString()->not->toBeEmpty();
        expect($messages['descriptions'][$feature->value] ?? null)->toBeString()->not->toBeEmpty();
    }
})->with(['bn', 'en']);

it('lists every institute feature in the web client', function () {
    $client = (string) file_get_contents(resource_path('js/api/features.ts'));

    foreach (FeatureKey::cases() as $feature) {
        expect($client)->toContain("'{$feature->value}'");
    }
});
