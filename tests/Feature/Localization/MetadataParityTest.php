<?php

use App\Support\Web\SpaShell;

/*
| The server renders page metadata (lang/{locale}/web.php) and the client
| updates it after navigation or a language change
| (resources/js/i18n/locales/{locale}/meta.json). Both must say the same.
*/

it('keeps server and client page metadata identical', function (string $locale) {
    $client = json_decode(
        file_get_contents(resource_path("js/i18n/locales/{$locale}/meta.json")),
        true,
        flags: JSON_THROW_ON_ERROR,
    )['meta'];

    $server = trans('web.meta', [], $locale);

    expect($server)->toBe($client)
        ->and(array_keys($server))->toBe(SpaShell::PAGES);
})->with(['bn', 'en']);
