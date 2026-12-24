{{-- «Bitte bestätigen» von eduksx/core im Kleid des Moduls; Felder und Ziele unverändert --}}
<!DOCTYPE html>
<html lang="de-CH">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ __('eduksx::auth.step_up_title') }} – {{ config('app.name') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @include('partials.color-scheme')
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <main class="mx-auto flex min-h-screen w-full max-w-md flex-col gap-5 p-6">
            <h1 class="mt-10 text-2xl font-semibold tracking-tight">{{ __('eduksx::auth.step_up_title') }}</h1>
            @if (session('status'))
                <p role="status" class="rounded-md border border-border bg-muted p-3 text-sm">{{ session('status') }}</p>
            @endif
            <p class="text-sm text-muted-foreground">{{ __('eduksx::auth.step_up_hint', ['minutes' => $minutes]) }}</p>
            <form method="post" action="{{ $action }}" class="flex flex-col gap-4">
                @csrf
                <div class="flex flex-col gap-1.5">
                    <label for="code" class="text-sm font-medium">{{ __('eduksx::auth.step_up_code') }}</label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus
                        class="h-9 rounded-md border border-input bg-background px-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    @error('code')
                        <p id="code-error" role="alert" class="text-sm text-destructive">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="inline-flex h-9 w-fit cursor-pointer items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ __('eduksx::auth.step_up_submit') }}</button>
            </form>
            @if (($provider = \EduKSX\Core\Federation\Federation::provider((string) session(\EduKSX\Core\Federation\Federation::SESSION_PROVIDER)))?->secondFactor)
                <p class="border-t border-border pt-5 text-sm">
                    <a href="{{ route('eduksx.federation.step-up', ['provider' => $provider->key]) }}" class="font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">Mit {{ $provider->label }} bestätigen</a>
                </p>
            @endif
        </main>
    </body>
</html>
