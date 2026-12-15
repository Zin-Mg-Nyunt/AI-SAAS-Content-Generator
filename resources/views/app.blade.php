<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #f7f7fa;
            }

            html.dark {
                background-color: #0f131c;
            }
        </style>

        @php
            $site = app(\App\Domain\Admin\PublicSiteSettings::class)->toArray();
        @endphp
        {{-- The favicon and website name from Settings → General (HLD A7); the files in public/ are the default. --}}
        @if ($site['favicon_url'])
            <link rel="icon" href="{{ $site['favicon_url'] }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif
        <meta name="site-name" content="{{ $site['site_name'] }}">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        {{--
            Landing page SEO (HLD C1, A4.3): printed server-side from the page props so
            crawlers and link previews see them without JavaScript. The data-inertia keys
            match the head-key values in pages/public/Landing.vue, so Inertia replaces these
            tags on load instead of duplicating them.
        --}}
        @php
            $landingSettings = ($page['component'] ?? null) === 'public/Landing'
                ? ($page['props']['settings'] ?? null)
                : null;
        @endphp
        <x-inertia::head>
            @if ($landingSettings)
                <title>{{ $landingSettings['site_name'] }}</title>
                <meta name="description" content="{{ $landingSettings['description'] }}" data-inertia="description">
                <meta property="og:type" content="website" data-inertia="og:type">
                <meta property="og:site_name" content="{{ $landingSettings['site_name'] }}" data-inertia="og:site_name">
                <meta property="og:title" content="{{ $landingSettings['site_name'] }}" data-inertia="og:title">
                <meta property="og:description" content="{{ $landingSettings['description'] }}" data-inertia="og:description">
                <meta property="og:url" content="{{ url()->current() }}" data-inertia="og:url">
                @if (! empty($landingSettings['logo_url']))
                    <meta property="og:image" content="{{ $landingSettings['logo_url'] }}" data-inertia="og:image">
                @endif
                <meta name="twitter:card" content="summary" data-inertia="twitter:card">
            @else
                <title>{{ $site['site_name'] }}</title>
            @endif
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
