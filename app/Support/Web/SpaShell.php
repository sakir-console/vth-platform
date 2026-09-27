<?php

namespace App\Support\Web;

use Illuminate\Http\Response;

/**
 * Renders the Blade shell that boots the Vue application, with metadata for
 * the requested page. The shell is Bangla-first: the server always renders
 * the default locale, and the client updates metadata when the reader
 * switches language. Not server-side rendering.
 */
final class SpaShell
{
    /** Pages with server-rendered metadata (lang/{locale}/web.php → meta), in file order. */
    public const PAGES = ['home', 'login', 'staffLogin', 'account', 'accountPassword', 'instituteRegistration', 'applications', 'adminPanel', 'contentPanel', 'institutePanel', 'instructorRegistration', 'instructorApplications', 'instructorPanel', 'guardianRegistration', 'guardianPanel', 'studentPanel', 'notFound'];

    public function render(string $page, int $status = 200, bool $noindex = false): Response
    {
        $locale = (string) config('vth.default_locale');

        return response()->view('app', [
            'locale' => $locale,
            'meta' => [
                'title' => __("web.meta.{$page}.title", [], $locale),
                'description' => __("web.meta.{$page}.description", [], $locale),
                'ogLocale' => __('web.og_locale', [], $locale),
                'siteName' => __('web.site_name', [], $locale),
                'noindex' => $noindex,
            ],
        ], $status);
    }
}
