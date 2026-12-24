<?php

namespace App\Auth;

use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Zweiter Faktor der lokalen Konten: TOTP (Pflicht ab der ersten Anmeldung), Wiederherstellungscodes oder Passkey. Ein
 * Passkey ohne Passwort gilt als beide Faktoren (KONZEPT-ANMELDUNG).
 */
final class TwoFactor
{
    private const CONFIRMED = 'auth.two_factor_confirmed_at';

    private const PENDING = 'login.pending';

    private const PENDING_SECONDS = 600;

    /** Ausschalten geht nur lokal und in Tests. */
    public static function required(): bool
    {
        return (bool) config('sign.access.second_factor') || ! app()->environment(['local', 'testing']);
    }

    /** Nach der Höchstdauer endet auch eine Sitzung, die dauernd genutzt wird (OWASP ASVS V7). */
    public static function confirmed(Request $request): bool
    {
        $since = $request->session()->get(self::CONFIRMED);

        return is_int($since) && now()->getTimestamp() - $since < (int) config('sign.access.session_hours') * 3600;
    }

    /** Passwort war richtig; der zweite Schritt folgt. */
    public function begin(Request $request, User $user, bool $federated = false): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::PENDING, [$user->id, now()->getTimestamp(), $federated]);
    }

    /** Kam die Person über das Schulkonto statt mit dem Passwort? */
    public function pendingFederated(Request $request): bool
    {
        return ($request->session()->get(self::PENDING)[2] ?? false) === true;
    }

    public function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || now()->getTimestamp() - (int) $pending[1] > self::PENDING_SECONDS) {
            return null;
        }
        $user = User::query()->whereKey($pending[0])->first();

        return $user !== null && $user->isActive() ? $user : null;
    }

    public function start(User $user): string
    {
        $secret = Totp::secret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }

    /** @return list<string>|null Wiederherstellungscodes im Klartext (nur dieses Mal); null = Code falsch */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || ! $this->totp($user, $code)) {
            return null;
        }
        ['plain' => $plain, 'hashes' => $hashes] = RecoveryCodes::generate();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $hashes])->save();
        LocalLogin::log('mfa.enabled', $user->organization_id, new Actor('user', $user->id));

        return $plain;
    }

    /** Code aus der App oder Wiederherstellungscode (wird verbraucht). */
    public function check(User $user, string $code): bool
    {
        if (! $user->hasTotp()) {
            return false;
        }
        if ($this->totp($user, $code)) {
            return true;
        }
        $remaining = RecoveryCodes::use($code, $user->two_factor_recovery_codes ?? []);
        if ($remaining === null) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
        LocalLogin::log('mfa.recovery_used', $user->organization_id, new Actor('user', $user->id), ['remaining' => count($remaining)]);

        return true;
    }

    /** Sitzung beginnen; beide Faktoren sind geprüft. `$stepUp`: die Person hat sie eben hier bestätigt. */
    public function signIn(Request $request, User $user, bool $stepUp = true): void
    {
        $request->session()->forget(self::PENDING);
        if ($stepUp) {
            StepUp::confirmed($request, accountId: $user->id);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(self::CONFIRMED, now()->getTimestamp());
    }

    private function totp(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }
}
