<?php

namespace App\Http\Controllers\Auth;

use App\Auth\TwoFactor;
use App\Models\User;
use Closure;
use Com\Tecnick\Barcode\Barcode;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Auth\PasskeyFailed;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Anmeldung mit lokalem Konto: Passwort und Code, oder Passkey. Keine Registrierung; Konten legt die Administration an. */
final class LoginController
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function show(): Response
    {
        Inertia::clearHistory();

        return Inertia::render('auth/login', ['passkeys' => Passkeys::available()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:254'], 'password' => ['required', 'string', 'max:'.PasswordRules::MAX]]);
        $email = Str::lower(trim((string) $data['email']));
        $this->throttled($email, $request, 'email');
        $user = User::query()->where('email', $email)->first();
        // auch ohne Konto ein Vergleich, damit die Antwortzeit nichts über Konten verrät
        $matches = Hash::check((string) $data['password'], $user->password ?? self::dummyHash());
        if ($user === null || ! $matches || ! $user->isActive()) {
            LoginThrottle::hit($email, $request->ip());
            $this->log('login.failed', $user, ['step' => 'password']);
            throw ValidationException::withMessages(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        }
        LoginThrottle::clear($email, $request->ip());
        if (! TwoFactor::required()) {
            $this->log('login.succeeded', $user);
            $this->twoFactor->signIn($request, $user);

            return redirect()->intended('/ablage');
        }
        $this->twoFactor->begin($request, $user);

        return redirect($user->hasTotp() ? '/anmelden/code' : '/anmelden/einrichten');
    }

    public function code(Request $request): Response|RedirectResponse
    {
        $user = $this->twoFactor->pendingUser($request);

        return $user === null || ! $user->hasTotp() ? redirect('/anmelden') : Inertia::render('auth/code', ['account' => $user->email]);
    }

    public function verify(Request $request): RedirectResponse
    {
        return $this->withCode($request, function (User $user, string $code) use ($request): ?RedirectResponse {
            if (! $user->hasTotp() || ! $this->twoFactor->check($user, $code)) {
                return null;
            }
            $this->twoFactor->signIn($request, $user);

            return redirect()->intended('/ablage');
        });
    }

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $this->twoFactor->pendingUser($request);
        if ($user === null || $user->hasTotp()) {
            return redirect($user === null ? '/anmelden' : '/anmelden/code');
        }
        $secret = $user->two_factor_secret ?? $this->twoFactor->start($user);

        $uri = Totp::uri($secret, $user->email);
        $qr = (new Barcode)->getBarcodeObj('QRCODE,M', $uri, 192, 192, 'black')->getSvgCode();

        return Inertia::render('auth/setup', ['account' => $user->email, 'secret' => trim(chunk_split($secret, 4, ' ')), 'uri' => $uri, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($qr)]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        return $this->withCode($request, function (User $user, string $code) use ($request): ?RedirectResponse {
            $codes = $user->hasTotp() ? null : $this->twoFactor->confirm($user, $code);
            if ($codes === null) {
                return null;
            }
            $this->twoFactor->signIn($request, $user);

            return redirect('/anmelden/ersatzcodes')->with('recovery_codes', $codes);
        });
    }

    public function recoveryCodes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');

        return is_array($codes) ? Inertia::render('auth/recovery-codes', ['codes' => $codes]) : redirect('/ablage');
    }

    public function passkeyOptions(Request $request): JsonResponse
    {
        abort_unless(Passkeys::available(), 404);

        return new JsonResponse(Passkeys::loginOptions($request));
    }

    public function passkey(Request $request): JsonResponse
    {
        abort_unless(Passkeys::available(), 404);
        $data = $request->validate(['credential' => ['required', 'string', 'max:20000']]);
        try {
            $id = Passkeys::login($request, (string) $data['credential'], fn (string $id): bool => User::query()->find($id)?->isActive() ?? false);
        } catch (PasskeyFailed) {
            throw ValidationException::withMessages(['credential' => 'Die Anmeldung mit Passkey hat nicht geklappt. Bitte nochmals versuchen oder das Passwort verwenden.']);
        }
        $this->twoFactor->signIn($request, User::query()->findOrFail($id), passkey: true);

        return new JsonResponse(['next' => redirect()->intended('/ablage')->getTargetUrl()]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();
        if ($user instanceof User) {
            $this->log('session.logout', $user);
        }

        return redirect('/anmelden')->with('status', 'Sie sind abgemeldet.');
    }

    /** @param  Closure(User, string): ?RedirectResponse  $check */
    private function withCode(Request $request, Closure $check): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->twoFactor->pendingUser($request);
        if ($user === null) {
            return redirect('/anmelden');
        }
        $key = 'totp:'.$user->id;
        $this->throttled($key, $request, 'code');
        $response = $check($user, (string) $data['code']);
        if ($response === null) {
            LoginThrottle::hit($key, $request->ip());
            $this->log('login.failed', $user, ['step' => 'totp']);
            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht. Bitte den aktuellen Code aus der App eingeben.']);
        }
        LoginThrottle::clear($key, $request->ip());
        $this->log('login.succeeded', $user);

        return $response;
    }

    private function throttled(string $key, Request $request, string $field): void
    {
        $wait = LoginThrottle::blockedFor($key, $request->ip());
        if ($wait > 0) {
            $this->log('login.locked', null, ['wait_seconds' => $wait]);
            throw ValidationException::withMessages([$field => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals."]);
        }
    }

    /** @param  array<string, mixed>  $details */
    private function log(string $event, ?User $user, array $details = []): void
    {
        LocalLogin::log($event, (string) config('sign.organization_id'), $user === null ? null : new Actor('user', $user->id), $details);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}
