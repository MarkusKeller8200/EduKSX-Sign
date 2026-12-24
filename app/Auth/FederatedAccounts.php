<?php

namespace App\Auth;

use App\Accounts\AccountService;
use App\Mail\LoginLinkChanged;
use App\Models\User;
use EduKSX\Core\Federation\AccountResolver;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\ManagesIdentityLinks;
use EduKSX\Core\Federation\ModeAccounts;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Konten von EduKSX-Sign für die Anmeldung über den Mandanten der Schule (SGN-G-05, KONZEPT-ANMELDUNG AN12). Ein neues
 * Konto entsteht dabei nie: Die Administration legt es an, die Person verknüpft es einmal mit ihrem Passwort.
 */
final class FederatedAccounts implements AccountResolver, ManagesIdentityLinks, ModeAccounts
{
    /** So viele Notfallkonten müssen vor dem Umschalten bereitstehen (SGN-G-05). */
    public const EMERGENCY_ACCOUNTS = 2;

    private const CONFIRMED = 'sign.second_factor_confirmed';

    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function find(string $accountId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->find($accountId) : null;
    }

    public function findByLogin(string $login): ?User
    {
        return User::query()->where('email', Str::lower(trim($login)))->first();
    }

    public function isLocked(Authenticatable $account): bool
    {
        return ! self::user($account)->isActive();
    }

    public function isPrivileged(Authenticatable $account): bool
    {
        return Gate::forUser(self::user($account))->allows('administration.access');
    }

    public function verifyPassword(Authenticatable $account, #[\SensitiveParameter] string $password): bool
    {
        $user = self::user($account);
        if (! Hash::check($password, (string) $user->password)) {
            return false;
        }

        // Der Core fragt beim Verknüpfen nur Verwaltungskonten nach dem Code. Mit dem Passwort allein könnte sonst jemand
        // das eigene Schulkonto an ein fremdes Konto hängen und dessen zweiten Faktor umgehen.
        return $this->isPrivileged($user) || ! request()->routeIs('eduksx.federation.link.confirm') || ! TwoFactor::required() || ! $user->hasTotp()
            || $this->verifySecondFactor($user, (string) request()->string('code'));
    }

    public function verifySecondFactor(Authenticatable $account, #[\SensitiveParameter] string $code): bool
    {
        $valid = $this->twoFactor->check(self::user($account), $code);
        if ($valid) {
            // gilt auch für die Anmeldung, die in derselben Anfrage folgt; derselbe Code liesse sich kein zweites Mal verwenden
            request()->attributes->set(self::CONFIRMED, (string) $account->getAuthIdentifier());
        }

        return $valid;
    }

    public function provision(Identity $identity): ?Authenticatable
    {
        return null;
    }

    public function login(Request $request, Authenticatable $account, Identity $identity): Response
    {
        $user = self::user($account);
        if ($identity->providerFactor || ! TwoFactor::required() || $request->attributes->get(self::CONFIRMED) === $user->id) {
            $this->twoFactor->signIn($request, $user, stepUp: false);

            return redirect()->intended('/ablage');
        }
        // der Anbieter belegt keinen zweiten Faktor: eigener Code wie nach dem Passwort
        $this->twoFactor->begin($request, $user, federated: true);

        return redirect($user->hasTotp() ? '/anmelden/code' : '/anmelden/einrichten');
    }

    public function isEmergency(Authenticatable $account): bool
    {
        return self::user($account)->is_emergency;
    }

    public function isExternal(Authenticatable $account): bool
    {
        return false;
    }

    public function emergencyAccountsReady(): bool
    {
        return self::readyEmergencyAccounts() >= self::EMERGENCY_ACCOUNTS;
    }

    public static function readyEmergencyAccounts(): int
    {
        return User::query()->where('is_emergency', true)->whereNull('disabled_at')->whereNotNull('two_factor_confirmed_at')->whereNotNull('password_changed_at')->count();
    }

    public function revokeLocalSessions(Authenticatable $except): void
    {
        $keep = User::query()->where('is_emergency', true)->pluck('id')->push((string) $except->getAuthIdentifier());
        AccountService::endSessions(User::query()->whereNotIn('id', $keep)->pluck('id')->all());
    }

    /** @return iterable<string> */
    public function activeAccountIds(): iterable
    {
        return User::query()->whereNull('disabled_at')->orderBy('id')->pluck('id')->all();
    }

    public function deactivate(string $accountId): void
    {
        $user = $this->find($accountId);
        if ($user !== null && $user->isActive()) {
            app(AccountService::class)->setActive($user, false);
        }
    }

    public function hasOtherLogin(Authenticatable $account, string $provider): bool
    {
        return self::user($account)->password !== null && AuthMode::current() === 'local';
    }

    public function mayManageLinks(Authenticatable $manager, Authenticatable $account): bool
    {
        return self::user($manager)->organization_id === self::user($account)->organization_id && Gate::forUser(self::user($manager))->allows('users.manage');
    }

    public function endingLink(string $accountId, string $provider): void
    {
        AccountService::endSessions([$accountId]);
    }

    public function linkChanged(Authenticatable $account, string $provider, string $change): void
    {
        // Verknüpfen und Lösen meldet schon `tell`; hier nur, was ohne Änderung der Verknüpfung geschieht
        if ($change !== 'unlinked') {
            self::tell(self::user($account));
        }
    }

    /** Bei jeder Verknüpfung und jedem Lösen, egal auf welchem Weg (Ereignis des Core). */
    public static function tell(?User $user): void
    {
        if ($user !== null && $user->isActive()) {
            Mail::to($user->email)->queue(new LoginLinkChanged);
        }
    }

    private static function user(Authenticatable $account): User
    {
        return $account instanceof User ? $account : throw new \LogicException('Unbekanntes Kontomodell.');
    }
}
