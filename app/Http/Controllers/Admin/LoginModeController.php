<?php

namespace App\Http\Controllers\Admin;

use App\Auth\FederatedAccounts;
use App\Auth\SchoolLogin;
use App\Http\Controllers\PageController;
use App\Models\User;
use App\Support\LocalTime;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\AuthModeRefused;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Anmeldung: lokale Konten oder Schulkonto (KONZEPT-ANMELDUNG §2). */
final class LoginModeController
{
    private const REASONS = [
        'probe_missing' => 'Bitte zuerst die Probeanmeldung mit dem Schulkonto machen und danach innert 10 Minuten umschalten.',
        'emergency_missing' => 'Es braucht zuerst zwei bereite Notfallkonten.',
        'step_up_missing' => 'Bitte zuerst Ihre Identität bestätigen.',
        'passkey_missing' => 'Bitte zuerst mit einem Passkey bestätigen.',
    ];

    public function show(Request $request): Response
    {
        $probe = $request->session()->get(AuthMode::SESSION_PROBE);
        $active = User::query()->whereNull('disabled_at')->where('is_emergency', false)->pluck('id');

        return Inertia::render('admin/login-mode', [
            'mode' => AuthMode::current(),
            'provider' => SchoolLogin::button(),
            'probe' => is_array($probe) && ($probe['account'] ?? null) === PageController::user($request)->id && now()->getTimestamp() - (int) ($probe['at'] ?? 0) <= AuthMode::PROBE_SECONDS,
            'emergency' => ['ready' => FederatedAccounts::readyEmergencyAccounts(), 'needed' => FederatedAccounts::EMERGENCY_ACCOUNTS],
            'accounts' => ['total' => $active->count(), 'linked' => Federation::enabled() ? $active->filter(fn (string $id): bool => IdentityLinks::isLinked($id))->count() : 0],
            'grace_ends_at' => LocalTime::iso(AuthMode::graceEndsAt()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $mode = (string) $request->validate(['mode' => ['required', Rule::in(['local', 'federated'])]])['mode'];
        try {
            AuthMode::switchTo($request, $mode, PageController::user($request));
        } catch (AuthModeRefused $e) {
            throw ValidationException::withMessages(['mode' => self::REASONS[$e->reason] ?? 'Das Umschalten ist nicht möglich. Bitte die Einrichtung auf dem Server prüfen.']);
        }

        return back()->with('status', $mode === 'local' ? 'Alle Konten melden sich wieder mit Passwort und Code an.' : 'Die Anmeldung läuft jetzt über das Schulkonto.');
    }
}
