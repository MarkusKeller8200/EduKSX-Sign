<?php

namespace App\Accounts;

use App\Documents\FileVault;
use App\Documents\FolderService;
use App\Enums\ParticipantStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\SignatureProcess;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Support\Refused;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Konten anlegen, ändern, sperren und löschen; jede Änderung steht im Sicherheitsprotokoll. */
final class AccountService
{
    public function __construct(private readonly FolderService $folders, private readonly FileVault $vault) {}

    /** @return array{user: User, password: string} Startpasswort nur hier im Klartext; die Person ändert es bei der ersten Anmeldung */
    public function create(string $organizationId, string $name, string $email, Role $role, bool $emergency = false): array
    {
        $password = self::startPassword();
        $email = Str::lower(trim($email));
        if (User::query()->where('email', $email)->exists()) {
            throw new Refused('email_taken', 'Zu dieser E-Mail-Adresse gibt es schon ein Konto.', 422);
        }
        $user = DB::transaction(function () use ($organizationId, $name, $email, $role, $password, $emergency): User {
            $user = new User(['organization_id' => $organizationId, 'name' => trim($name), 'email' => $email, 'role' => $role, 'password' => $password]);
            $user->forceFill(['is_emergency' => $emergency])->save();
            $this->folders->ensureDefaults($user);
            self::log('account.created', $user, ['role' => $role->value] + ($emergency ? ['emergency' => true] : []));

            return $user;
        });

        return ['user' => $user, 'password' => $password];
    }

    public function update(User $user, string $name, Role $role): void
    {
        DB::transaction(function () use ($user, $name, $role): void {
            if ($user->role !== $role) {
                $this->assertAdminRemains($user);
                self::log('account.role_changed', $user, ['from' => $user->role->value, 'to' => $role->value]);
            }
            $user->fill(['name' => trim($name), 'role' => $role])->save();
        });
    }

    public function setActive(User $user, bool $active): void
    {
        DB::transaction(function () use ($user, $active): void {
            if (! $active) {
                $this->assertAdminRemains($user);
                self::endSessions([$user->id]);
            }
            $user->forceFill(['disabled_at' => $active ? null : now(), 'deletion_announced_at' => null])->save();
            self::log($active ? 'account.enabled' : 'account.disabled', $user);
        });
    }

    /** Neues Startpasswort, zweiter Faktor, Passkeys und Verknüpfung mit dem Schulkonto weg: für Personen, die sich nicht mehr anmelden können. */
    public function resetAccess(User $user): string
    {
        $password = self::startPassword();
        DB::transaction(function () use ($user, $password): void {
            $user->forceFill([
                'password' => $password, 'password_changed_at' => null, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null, 'two_factor_last_step' => null,
            ])->save();
            Passkeys::forgetAccount($user->id);
            IdentityLinks::forgetAccount($user->id);
            self::endSessions([$user->id]);
            self::log('account.access_reset', $user);
        });

        return $password;
    }

    /** Konto mit der ganzen Ablage endgültig löschen (Austritt, SGN-P-07). Nur gesperrte Konten ohne laufende Prozesse. */
    public function delete(User $user): void
    {
        if ($user->isActive()) {
            throw new Refused('account_active', 'Bitte das Konto zuerst sperren.');
        }
        $running = SignatureProcess::query()->where('initiator_id', $user->id)->where('status', ProcessStatus::Running->value)->exists()
            || SignatureRequest::query()->where('user_id', $user->id)->where('status', 'open')->exists()
            // nacheinander: auch wer noch nicht an der Reihe ist
            || SignatureProcess::query()->where('status', ProcessStatus::Running->value)->whereHas('participants', fn ($q) => $q->where('user_id', $user->id)->whereIn('status', [ParticipantStatus::Open->value, ParticipantStatus::Notified->value]))->exists();
        if ($running) {
            throw new Refused('account_in_use', 'Die Person hat noch laufende Prozesse oder offene Anfragen. Bitte diese zuerst abschliessen oder zurückziehen.');
        }
        $keys = DocumentVersion::query()->where('user_id', $user->id)->pluck('storage_key')->flatMap(fn (string $key): array => [$key, FileVault::previewKey($key)])->all();
        DB::transaction(function () use ($user, $keys): void {
            self::log('account.deleted', $user);
            Passkeys::forgetAccount($user->id);
            IdentityLinks::forgetAccount($user->id);
            // Entwürfe gehören zur Person; abgeschlossene Prozesse bleiben als Nachweis der anderen Beteiligten
            foreach (SignatureProcess::query()->where('initiator_id', $user->id)->where('status', ProcessStatus::Draft->value)->get() as $draft) {
                if ($draft->work_storage_key !== null) {
                    $keys[] = $draft->work_storage_key;
                }
                $draft->delete();
            }
            // der Nachweis der anderen nennt weiterhin, wer den Prozess gestartet hat
            SignatureProcess::query()->where('initiator_id', $user->id)->whereNull('sender_label')->update(['sender_label' => $user->name]);
            // Ordner verweisen auf Dokumente mit «restrict»: zuerst die Dokumente
            Document::query()->where('user_id', $user->id)->get()->each->delete();
            $user->delete();
            DB::afterCommit(fn () => array_map($this->vault->delete(...), $keys));
        });
    }

    private function assertAdminRemains(User $user): void
    {
        if ($user->role === Role::Admin && ! User::query()->where('role', Role::Admin->value)->whereNull('disabled_at')->whereKeyNot($user->id)->lockForUpdate()->exists()) {
            throw new Refused('last_admin', 'Mindestens ein aktives Konto der Administration muss bleiben.');
        }
    }

    /** @param  array<int, string>  $userIds */
    public static function endSessions(array $userIds): void
    {
        foreach (array_chunk($userIds, 500) as $ids) {
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
        }
    }

    public static function startPassword(): string
    {
        // gut abzutippen: ohne leicht verwechselbare Zeichen, rund 95 Bit
        $alphabet = 'abcdefghijkmnpqrstuvwxyz23456789';
        $groups = [];
        for ($i = 0; $i < 5; $i++) {
            $groups[] = implode('', array_map(fn (): string => $alphabet[random_int(0, 31)], range(1, 4)));
        }

        return implode('-', $groups);
    }

    /** @param  array<string, mixed>  $details */
    private static function log(string $action, User $user, array $details = []): void
    {
        $actor = Auth::id();
        SecurityLog::record($action, $user->organization_id, ['account' => $user->id] + $details, null, is_string($actor) ? new Actor('user', $actor) : Actor::console());
    }
}
