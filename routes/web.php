<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\InfoController;
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

// Öffentliche Seiten ohne Personendaten
Route::get('/', [InfoController::class, 'start']);
Route::get('/hilfe', [InfoController::class, 'show'])->defaults('page', 'hilfe');
Route::get('/datenschutz', [InfoController::class, 'show'])->defaults('page', 'datenschutz');
Route::get('/rechtliches', [InfoController::class, 'show'])->defaults('page', 'rechtliches');
Route::get('/impressum', [InfoController::class, 'show'])->defaults('page', 'impressum');
Route::get('/versionen', [InfoController::class, 'show'])->defaults('page', 'versionen');
Route::get('/ki-hinweise', [InfoController::class, 'show'])->defaults('page', 'ki-hinweise');
Route::get('/entwickler', [InfoController::class, 'show'])->defaults('page', 'entwickler');
Route::get('/api/docs', [InfoController::class, 'show'])->defaults('page', 'api/docs');
Route::get('/sitemap', [InfoController::class, 'sitemap']);
Route::get('/openapi/sign-v1.json', [InfoController::class, 'openapi']);

Route::middleware('guest')->group(function (): void {
    Route::get('/anmelden', [LoginController::class, 'show'])->name('login');
    Route::post('/anmelden', [LoginController::class, 'store'])->middleware('throttle:sign-login');
    Route::get('/anmelden/code', [LoginController::class, 'code']);
    Route::post('/anmelden/code', [LoginController::class, 'verify'])->middleware('throttle:sign-login');
    Route::get('/anmelden/einrichten', [LoginController::class, 'setup']);
    Route::post('/anmelden/einrichten', [LoginController::class, 'confirm'])->middleware('throttle:sign-login');
    Route::post('/anmelden/passkey/optionen', [LoginController::class, 'passkeyOptions'])->middleware('throttle:sign-login');
    Route::post('/anmelden/passkey', [LoginController::class, 'passkey'])->middleware('throttle:sign-login');
});

Route::middleware('auth')->post('/abmelden', [LoginController::class, 'destroy']);

Route::middleware(['auth', 'second-factor'])->group(function (): void {
    Route::get('/anmelden/ersatzcodes', [LoginController::class, 'recoveryCodes']);
    Route::pattern('id', '[0-9a-fA-F-]{36}');

    Route::middleware('can:documents.read')->group(function (): void {
        Route::get('/ablage', [PageController::class, 'storage']);
        Route::get('/ablage/dokument/{id}', [PageController::class, 'document']);
    });
    Route::get('/prozesse', [PageController::class, 'processes'])->middleware('can:processes.read');
    Route::get('/prozesse/{id}', [PageController::class, 'process'])->middleware('can:processes.read');
    Route::get('/prozesse/{id}/bearbeiten', [PageController::class, 'wizard'])->middleware('can:processes.write');
    Route::get('/eingang', [PageController::class, 'inbox'])->middleware('can:requests.write');
    Route::get('/eingang/{id}', [PageController::class, 'request'])->middleware('can:requests.write');
    Route::get('/pruefen', [PageController::class, 'verification'])->middleware('can:seals.verify');
    Route::get('/abgleich', [PageController::class, 'sync'])->middleware('can:sync.write');

    Route::get('/konto', [AccountController::class, 'show']);
    Route::get('/konto/passwort', [AccountController::class, 'editPassword']);
    Route::put('/konto/passwort', [AccountController::class, 'updatePassword'])->middleware('throttle:sign-login');
    Route::middleware('eduksx.step-up')->group(function (): void {
        Route::get('/konto/export', [AccountController::class, 'export']);
        Route::post('/konto/schulkonto', [AccountController::class, 'linkSchool']);
        Route::delete('/konto/schulkonto', [AccountController::class, 'unlinkSchool']);
        Route::post('/konto/passkeys/optionen', [AccountController::class, 'passkeyOptions']);
        Route::post('/konto/passkeys', [AccountController::class, 'storePasskey']);
        Route::delete('/konto/passkeys/{id}', [AccountController::class, 'destroyPasskey']);
    });

    Route::prefix('admin')->middleware('can:administration.access')->group(function (): void {
        Route::get('/', Admin\OverviewController::class);
        Route::middleware('can:users.manage')->group(function (): void {
            Route::get('/konten', [Admin\UserController::class, 'index']);
            Route::middleware('eduksx.step-up')->group(function (): void {
                Route::post('/konten', [Admin\UserController::class, 'store']);
                Route::put('/konten/{id}', [Admin\UserController::class, 'update']);
                Route::put('/konten/{id}/status', [Admin\UserController::class, 'status']);
                Route::post('/konten/{id}/zuruecksetzen', [Admin\UserController::class, 'reset']);
                Route::delete('/konten/{id}', [Admin\UserController::class, 'destroy']);
            });
        });
        Route::middleware('can:users.manage')->group(function (): void {
            Route::get('/anmeldung', [Admin\LoginModeController::class, 'show']);
            Route::put('/anmeldung', [Admin\LoginModeController::class, 'update'])->middleware('eduksx.step-up');
        });
        Route::middleware('can:settings.manage')->group(function (): void {
            Route::get('/angaben', [Admin\OperatorController::class, 'edit']);
            Route::put('/angaben', [Admin\OperatorController::class, 'update'])->middleware('eduksx.step-up');
        });
        Route::middleware('can:service_accounts.manage')->group(function (): void {
            Route::get('/module', [Admin\ServiceAccountController::class, 'index']);
            Route::middleware('eduksx.step-up')->group(function (): void {
                Route::post('/module', [Admin\ServiceAccountController::class, 'store']);
                Route::post('/module/{id}/tokens', [Admin\ServiceAccountController::class, 'token']);
                Route::delete('/module/{id}/tokens/{token}', [Admin\ServiceAccountController::class, 'revoke']);
                Route::put('/module/{id}/status', [Admin\ServiceAccountController::class, 'status']);
            });
        });
        Route::middleware(['can:storage.inspect', 'eduksx.step-up'])->group(function (): void {
            Route::get('/ablage-zugriff', [Admin\StorageAccessController::class, 'index']);
            Route::post('/ablage-zugriff', [Admin\StorageAccessController::class, 'store']);
            Route::get('/ablage-zugriff/{id}', [Admin\StorageAccessController::class, 'show']);
            Route::get('/ablage-zugriff/{id}/dokumente/{document}', [Admin\StorageAccessController::class, 'content']);
            Route::get('/ablage-zugriff/{id}/export', [Admin\StorageAccessController::class, 'export']);
            Route::delete('/ablage-zugriff/{id}', [Admin\StorageAccessController::class, 'end']);
        });
    });
});
