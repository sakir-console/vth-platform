<?php

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\FeatureKey;

/*
| The account page names the feature that paused a refused page from the
| page's own permission (resources/js/router/guards.ts). The client's map
| (FEATURE_PERMISSIONS in resources/js/api/features.ts) must say exactly
| what FeatureKey::permissions() says, and every gated permission must
| belong to exactly one feature.
*/

it('keeps the client feature-permission map identical to the server', function () {
    $source = (string) file_get_contents(resource_path('js/api/features.ts'));
    preg_match('/export const FEATURE_PERMISSIONS[^=]*=\s*\{(.*?)\n\};/s', $source, $block);
    expect($block)->toHaveKey(1);

    preg_match_all('/^\s{4}([a-z_]+):\s*\[(.*?)\]/ms', $block[1], $entries, PREG_SET_ORDER);
    $client = [];

    foreach ($entries as [, $feature, $list]) {
        preg_match_all("/'([a-z_.]+)'/", $list, $keys);
        $client[$feature] = $keys[1];
    }

    $server = [];
    $owners = [];

    foreach (FeatureKey::cases() as $feature) {
        $server[$feature->value] = array_map(fn (PermissionKey $permission) => $permission->value, $feature->permissions());

        foreach ($server[$feature->value] as $permission) {
            $owners[$permission][] = $feature->value;
        }
    }

    expect($client)->toBe($server);

    foreach ($owners as $features) {
        expect($features)->toHaveCount(1);
    }
});
