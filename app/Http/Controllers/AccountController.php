<?php

namespace App\Http\Controllers;

use App\Accounts\PersonExport;
use App\Auth\TwoFactor;
use App\Documents\WorkFiles;
use App\Models\StorageAccessGrant;
use App\Models\User;
use App\Support\LocalTime;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\PasskeyFailed;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Eigenes Konto: Passwort, Passkeys, Voreinstellungen, Zugriffe anderer auf die eigene Ablage, Export. */
final class AccountController
{
    public function show(Request $request): Response
    {
        $user = PageController::user($request);

        return Inertia::render('account/index', [
            'account' => ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->label()],
            'passkeys' => Passkeys::available() ? Passkeys::forOwner($user->id) : null,
            ...PageController::preferences($user),
            'grants' => StorageAccessGrant::query()->where('owner_id', $user->id)->orderByDesc('created_at')->limit(50)->get()->map(fn (StorageAccessGrant $g): array => [
                'id' => $g->id, 'grantee_name' => $g->grantee_name, 'reason' => $g->reason, 'created_at' => LocalTime::iso($g->created_at), 'ends_at' => LocalTime::iso($g->ended_at ?? $g->expires_at),
            ]),
        ]);
    }

    public function editPassword(Request $request): Response
    {
        return Inertia::render('account/password', ['first' => PageController::user($request)->password_changed_at === null]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = PageController::user($request);
        $data = $request->validate(['current_password' => ['required', 'string', 'max:'.PasswordRules::MAX], 'password' => ['required', 'string', 'confirmed', PasswordRules::rule(TwoFactor::required())]]);
        if (! Hash::check($data['current_password'], (string) $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Das bisherige Passwort stimmt nicht.']);
        }
        if (Hash::check($data['password'], (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'Bitte ein neues Passwort wählen.']);
        }
        $user->forceFill(['password' => $data['password'], 'password_changed_at' => now()])->save();
        // andere Sitzungen beenden, falls das alte Passwort jemandem bekannt war
        DB::table('sessions')->where('user_id', $user->id)->where('id', '<>', $request->session()->getId())->delete();
        LocalLogin::log('password.changed', $user->organization_id, new Actor('user', $user->id));

        return redirect('/ablage')->with('status', 'Das Passwort ist geändert.');
    }

    public function passkeyOptions(Request $request): JsonResponse
    {
        abort_unless(Passkeys::available(), 404);
        $user = PageController::user($request);

        return new JsonResponse(Passkeys::registrationOptions($request, $user->id, $user->email));
    }

    public function storePasskey(Request $request): RedirectResponse
    {
        abort_unless(Passkeys::available(), 404);
        $data = $request->validate(['credential' => ['required', 'string', 'max:20000'], 'label' => ['required', 'string', 'max:'.Passkeys::LABEL_MAX]]);
        try {
            Passkeys::register($request, PageController::user($request)->id, $data['credential'], $data['label']);
        } catch (PasskeyFailed) {
            throw ValidationException::withMessages(['label' => 'Der Passkey liess sich nicht einrichten. Bitte nochmals versuchen.']);
        }

        return back()->with('status', 'Der Passkey ist eingerichtet.');
    }

    public function destroyPasskey(Request $request, string $id): RedirectResponse
    {
        abort_unless(Passkeys::available(), 404);
        $user = PageController::user($request);
        try {
            Passkeys::remove($user->id, $id, TwoFactor::required(), $user->hasTotp());
        } catch (PasskeyFailed) {
            throw ValidationException::withMessages(['label' => 'Dieser Passkey lässt sich nicht entfernen.']);
        }

        return back()->with('status', 'Der Passkey ist entfernt.');
    }

    public function export(Request $request, PersonExport $export): StreamedResponse
    {
        $user = PageController::user($request);
        LocalLogin::log('account.exported', $user->organization_id, new Actor('user', $user->id));

        return self::exportResponse($user, $export);
    }

    public static function exportResponse(User $user, PersonExport $export): StreamedResponse
    {
        return new StreamedResponse(fn () => WorkFiles::run(function (WorkFiles $work) use ($user, $export): void {
            $target = $work->path('export.zip');
            $export->write($user, $target, $work);
            readfile($target);
        }), 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="EduKSX-Sign-Export.zip"', 'Cache-Control' => 'private, no-store']);
    }
}
