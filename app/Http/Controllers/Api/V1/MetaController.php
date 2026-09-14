<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Public platform metadata so clients (web and Flutter) can discover the API
 * version and the languages they may request through Accept-Language.
 */
final class MetaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        /** @var array<string, array{name: string, native: string, dir: string}> $locales */
        $locales = config('vth.locales');

        return response()->json([
            'data' => [
                'api_version' => config('vth.api.version'),
                'locale' => app()->getLocale(),
                'default_locale' => config('vth.default_locale'),
                'supported_locales' => array_map(
                    fn (string $code, array $locale): array => [
                        'code' => $code,
                        'name' => $locale['name'],
                        'native_name' => $locale['native'],
                        'dir' => $locale['dir'],
                    ],
                    array_keys($locales),
                    $locales,
                ),
            ],
        ]);
    }
}
