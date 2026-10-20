<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="{{ ($indexable ?? false) ? 'index, follow' : 'noindex, nofollow' }}">
    @if (($indexable ?? false) && isset($canonical))
    <link rel="canonical" href="{{ $canonical }}">
    @endif
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" type="image/svg+xml" href="/brand/marcai-mark.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/app-icon-180.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ $appName ?? config('app.name', 'Marcaí') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="theme-color" content="#F4F4F6">
    @isset($shareMeta)
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $shareMeta['title'] }}">
    <meta property="og:title" content="{{ $shareMeta['title'] }}">
    <meta property="og:description" content="{{ $shareMeta['description'] }}">
    <meta property="og:image" content="{{ $shareMeta['image'] }}">
    <meta property="og:url" content="{{ $shareMeta['url'] }}">
    <meta name="description" content="{{ $shareMeta['description'] }}">
    @endisset
    @foreach ($structuredData ?? [] as $schema)
    <script type="application/ld+json">@json($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)</script>
    @endforeach

    <script>
        (function () {
            try {
                var zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

                if (zone && document.cookie.indexOf('marcai_tz=' + zone) === -1) {
                    document.cookie = 'marcai_tz=' + zone + ';path=/;max-age=31536000;samesite=lax';
                }
            } catch (e) {}

            try {
                var saved = localStorage.getItem('marcai:theme');
                var dark = saved
                    ? saved === 'dark'
                    : window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (dark) {
                    document.documentElement.classList.add('dark');
                    document.querySelector('meta[name="theme-color"]').setAttribute('content', '#0B0B0E');
                }
            } catch (e) {}
        })();
    </script>

    <title inertia>{{ $pageTitle ?? config('app.name', 'Marcaí') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="preload" as="style" href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet"></noscript>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="min-h-screen font-sans text-zinc-800 antialiased">
    @inertia
</body>
</html>
