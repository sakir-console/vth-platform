<?php

namespace App\Support\Web;

use Illuminate\Foundation\Vite;
use Illuminate\Http\Response;

/**
 * Renders the Blade shell that boots the Vue application, with metadata for
 * the requested page. The shell is Bangla-first: the server always renders
 * the default locale, and the client updates metadata when the reader
 * switches language. Not server-side rendering.
 *
 * Every shell carries a Content-Security-Policy that limits what the page
 * may fetch (pictures, media, fonts and fetch/XHR) to the application's own
 * origin and to blob:/data: URLs the page makes itself. The Studio draws
 * untrusted files (a .pptx, a PDF, a .lottie) in this page, so a URL that
 * one of them smuggles past the importers' own containment is still never
 * requested. Scripts and styles are not restricted here.
 */
final class SpaShell
{
    /** Pages with server-rendered metadata (lang/{locale}/web.php → meta), in file order. */
    public const PAGES = ['home', 'login', 'staffLogin', 'account', 'accountPassword', 'instituteRegistration', 'applications', 'adminPanel', 'contentPanel', 'institutePanel', 'instructorRegistration', 'instructorApplications', 'instructorPanel', 'guardianRegistration', 'guardianPanel', 'studentPanel', 'help', 'notFound'];

    public function __construct(private readonly Vite $vite) {}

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
        ], $status)->withHeaders([
            'Content-Security-Policy' => self::contentSecurityPolicy($this->hotUrl(), (string) config('app.asset_url')),
            'Referrer-Policy' => 'same-origin',
        ]);
    }

    /**
     * The page's fetch directives: its own origin, blob: and data: URLs, and the origins its assets come
     * from (a configured asset URL, or the Vite dev server while it runs, with its HMR socket).
     */
    public static function contentSecurityPolicy(?string $hotUrl = null, ?string $assetUrl = null): string
    {
        $assets = array_values(array_unique(array_filter([self::origin($assetUrl), self::origin($hotUrl)])));
        $sockets = ($hot = self::origin($hotUrl)) === null ? [] : [preg_replace('/^http/', 'ws', $hot)];
        $sources = fn (array $extra) => implode(' ', ["'self'", ...$extra, ...$assets]);

        return implode('; ', [
            'img-src '.$sources(['blob:', 'data:']),
            'media-src '.$sources(['blob:', 'data:']),
            'font-src '.$sources(['blob:', 'data:']),
            'connect-src '.trim($sources(['blob:', 'data:']).' '.implode(' ', $sockets)),
        ]);
    }

    private function hotUrl(): ?string
    {
        if (! $this->vite->isRunningHot()) {
            return null;
        }

        return trim((string) file_get_contents($this->vite->hotFile()));
    }

    /** The scheme, host and port of an http(s) URL, or null. */
    private static function origin(?string $url): ?string
    {
        $parts = parse_url(trim((string) $url));

        $host = is_array($parts) ? ($parts['host'] ?? '') : '';

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || preg_match('/^(?:[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*|\[[0-9A-Fa-f:.]+\])$/', $host) !== 1) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
