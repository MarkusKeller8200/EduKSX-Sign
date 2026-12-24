<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="EduKSX-Sign: Dokumente ablegen, elektronisch unterschreiben und unterschreiben lassen.">
        {{-- Suchmaschinen: nur, was eduksx/core erlaubt; Seiten mit Anmeldung bleiben immer noindex --}}
        <meta name="robots" content="{{ \EduKSX\Core\Http\SearchIndex::meta(request()) }}">
        {{-- Icons und Web-Manifest: Dateien aus @eduksx/ui (scripts/eduksx-icons.mjs) --}}
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="apple-mobile-web-app-title" content="Sign">
        <meta name="theme-color" content="#222222">
        <meta name="referrer" content="strict-origin-when-cross-origin">
        @include('partials.color-scheme')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'EduKSX-Sign') }}</title>
        </x-inertia::head>
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <x-inertia::app />
    </body>
</html>
