<?php

namespace App\Http\Middleware;

use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Nur mit bestätigtem zweitem Faktor in dieser Sitzung und aktivem Konto; sonst endet die Sitzung sofort. */
final class EnsureSecondFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isActive() && (TwoFactor::confirmed($request) || ! TwoFactor::required())) {
            // wer sich nur noch mit dem Schulkonto anmeldet, braucht kein eigenes Passwort
            $needsPassword = $user->password_changed_at === null && ($user->is_emergency || AuthMode::current() !== 'federated');

            return $needsPassword && ! $request->is('konto/passwort', 'anmelden/ersatzcodes') ? $this->changePassword($request) : $next($request);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            throw ProblemException::common(401, 'unauthenticated', 'Bitte neu anmelden.');
        }

        return redirect('/anmelden');
    }

    /** Startpasswort der Administration: zuerst ein eigenes wählen. */
    private function changePassword(Request $request): Response
    {
        if (($request->expectsJson() && ! $request->header('X-Inertia')) || $request->is('api/*')) {
            throw ProblemException::common(403, 'password_change_required', 'Bitte zuerst ein eigenes Passwort wählen.');
        }

        return redirect('/konto/passwort');
    }
}
