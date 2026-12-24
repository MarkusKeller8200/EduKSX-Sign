{{-- «Konto verknüpfen» von eduksx/core im Kleid des Moduls; Felder und Ziele unverändert --}}
@php
    $input = 'h-9 rounded-md border border-input bg-background px-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';
@endphp
<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        <title>{{ __('eduksx::auth.federation_link_title') }} – {{ config('app.name') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @include('partials.color-scheme')
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <main class="mx-auto flex min-h-screen w-full max-w-md flex-col gap-5 p-6">
            <h1 class="mt-10 text-2xl font-semibold tracking-tight">{{ __('eduksx::auth.federation_link_title') }}</h1>
            <p class="text-sm text-muted-foreground">{{ __('eduksx::auth.federation_link_hint') }}</p>
            <form method="post" action="{{ $action }}" class="flex flex-col gap-4">
                @csrf
                @error('login')
                    <p id="login-error" role="alert" class="text-sm text-destructive">{{ $message }}</p>
                @enderror
                <div class="flex flex-col gap-1.5">
                    <label for="login" class="text-sm font-medium">{{ __('eduksx::auth.federation_link_login') }}</label>
                    <input id="login" name="login" type="text" autocomplete="username" maxlength="255" required autofocus value="{{ old('login') }}" class="{{ $input }}"
                        @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="password" class="text-sm font-medium">{{ __('eduksx::auth.federation_link_password') }}</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" maxlength="1000" required class="{{ $input }}">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="code" class="text-sm font-medium">{{ __('eduksx::auth.federation_link_code') }}</label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="20" aria-describedby="code-hint" class="{{ $input }}">
                    <p id="code-hint" class="text-sm text-muted-foreground">{{ __('eduksx::auth.federation_link_code_hint') }}</p>
                </div>
                <button type="submit" class="inline-flex h-9 w-fit cursor-pointer items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ __('eduksx::auth.federation_link_submit') }}</button>
            </form>
            <form method="post" action="{{ $cancel }}">
                @csrf
                <button type="submit" class="inline-flex h-9 w-fit cursor-pointer items-center rounded-md border border-input bg-background px-4 text-sm font-medium hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ __('eduksx::auth.federation_link_cancel') }}</button>
            </form>
        </main>
    </body>
</html>
