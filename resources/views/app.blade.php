<!DOCTYPE html>
<html lang="{{ $locale }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b0714">
    <title>{{ $meta['title'] }}</title>
    <meta name="description" content="{{ $meta['description'] }}">
    @if ($meta['noindex'])
        <meta name="robots" content="noindex">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $meta['siteName'] }}">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    <meta property="og:locale" content="{{ $meta['ogLocale'] }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @if ($visualFixtures)
        <meta name="vth-visual-fixtures" content="enabled">
    @endif

    {{-- Apply the stored or system theme before first paint (unchanged from the approved design). --}}
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('vth-theme');
                var sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                document.documentElement.dataset.theme = saved || (sysDark ? 'dark' : 'light');
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body>
    <div id="app"></div>
    <noscript>{{ __('web.noscript') }}</noscript>
</body>
</html>
