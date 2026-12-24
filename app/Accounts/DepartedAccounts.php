<?php

namespace App\Accounts;

use App\Enums\Role;
use App\Mail\AccountDeletionAnnounced;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Refused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Gesperrte Konten nach der Frist samt Ablage löschen (SGN-P-07, Issue 16). Vorher erhält die Administration eine
 * Ankündigung; ohne diese löscht der Lauf nie, auch nicht, wenn die Frist beim Einschalten schon vorbei ist.
 */
final class DepartedAccounts
{
    public function __construct(private readonly AccountService $accounts) {}

    /** Frühester Zeitpunkt der Löschung; null = Konto aktiv oder automatisches Löschen aus. */
    public static function dueAt(User $user): ?CarbonImmutable
    {
        $days = self::days();
        if ($user->disabled_at === null || $days === 0) {
            return null;
        }
        $due = $user->disabled_at->addDays($days);
        $notice = ($user->deletion_announced_at ?? CarbonImmutable::now())->addDays(self::noticeDays());

        return $due->max($notice);
    }

    public function run(): void
    {
        if (self::days() === 0) {
            return;
        }
        $this->announce();
        foreach (User::query()->whereNotNull('disabled_at')->whereNotNull('deletion_announced_at')->get() as $user) {
            if (self::dueAt($user)?->isPast() === true) {
                try {
                    $this->accounts->delete($user);
                } catch (Refused) {
                    // noch laufende Prozesse: steht in der Verwaltung der Konten, der nächste Lauf versucht es wieder
                } catch (Throwable $e) {
                    // ein Fehler darf die übrigen Konten nicht aufhalten
                    Log::error('sign.accounts: Konto nicht gelöscht', ['account' => $user->id, 'exception' => $e::class]);
                }
            }
        }
    }

    private function announce(): void
    {
        $limit = now()->subDays(max(0, self::days() - self::noticeDays()));
        $groups = User::query()->whereNotNull('disabled_at')->whereNull('deletion_announced_at')->where('disabled_at', '<=', $limit)->get()->groupBy('organization_id');
        foreach ($groups as $organization => $users) {
            $users->each(fn (User $u): bool => $u->forceFill(['deletion_announced_at' => now()])->save());
            $first = $users->map(fn (User $u): ?CarbonImmutable => self::dueAt($u))->filter()->min();
            $admins = User::query()->where('organization_id', $organization)->where('role', Role::Admin->value)->where('is_emergency', false)->whereNull('disabled_at')->pluck('email');
            foreach ($admins as $email) {
                Mail::to($email)->queue(new AccountDeletionAnnounced($users->count(), (string) $first?->setTimezone(LocalTime::ZONE)->format('d.m.Y')));
            }
        }
    }

    private static function days(): int
    {
        return max(0, (int) config('sign.retention.departed_account_days'));
    }

    private static function noticeDays(): int
    {
        return max(1, (int) config('sign.retention.departed_notice_days'));
    }
}
