<?php

use App\Documents\UploadRejected;
use App\Http\Middleware\EnsureSecondFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\UseOrganization;
use App\Pdf\ConversionFailed;
use App\Support\Refused;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Http\Problem;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // API des angemeldeten Kontos: Sitzung und CSRF-Schutz wie die Oberfläche
            Route::prefix('api/v1')->middleware(['web', 'auth', 'second-factor', 'throttle:sign-api'])->group(base_path('routes/api.php'));
            // API für andere Module (Dienst-Token) und Meldungen des Signaturdienstes: ohne Sitzung
            Route::middleware(['throttle:sign-modules'])->group(base_path('routes/modules.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hinter einem Reverse Proxy: HTTPS und Client-IP aus den Proxy-Headern übernehmen
        $middleware->trustProxies(at: explode(',', (string) env('SIGN_TRUSTED_PROXIES', '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16')));
        $middleware->web(append: [
            SessionTimeout::class,
            UseOrganization::class,
            HandleInertiaRequests::class,
        ]);
        $middleware->alias(['second-factor' => EnsureSecondFactor::class]);
        $middleware->redirectGuestsTo('/anmelden');
        $middleware->redirectUsersTo('/ablage');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Codes und Schlüssel nie als «old input» in der Sitzung
        $exceptions->dontFlash(['code', 'password', 'password_confirmation', 'credential']);
        $exceptions->dontReport([Refused::class, UploadRejected::class, ConversionFailed::class]);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        // Fachliche Regeln, abgewiesene Dateien und misslungene Umwandlungen als problem+json (API-Standard A6)
        $exceptions->map(Refused::class, fn (Refused $e) => ProblemException::common($e->status, $e->reason, $e->getMessage()));
        $exceptions->map(UploadRejected::class, fn (UploadRejected $e) => ProblemException::common($e->reason === 'scan_unavailable' ? 503 : 422, 'upload_'.$e->reason, $e->getMessage()));
        $exceptions->map(ConversionFailed::class, fn (ConversionFailed $e) => ProblemException::common(422, 'conversion_'.$e->reason, $e->getMessage()));
        Problem::register($exceptions);
    })->create();
