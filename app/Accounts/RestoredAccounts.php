<?php

namespace App\Accounts;

use App\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Nach dem Zurückspielen einer Sicherung gelten Sperren, Rollen und zurückgesetzte Zugänge wieder, die seither
 * entstanden. Das Sicherheitsprotokoll kommt nicht aus der Sicherung und kennt sie noch (DB-Standard C2, SGN-G-14).
 */
final class RestoredAccounts
{
    public static function apply(CarbonImmutable $backupCreatedAt): void
    {
        $events = DB::table('security_events')->where('occurred_at', '>=', $backupCreatedAt->utc()->format('Y-m-d H:i:s'))
            ->whereIn('action', ['account.disabled', 'account.enabled', 'account.role_changed', 'account.access_reset'])->orderBy('id')->get(['action', 'details', 'occurred_at']);
        foreach ($events as $event) {
            $details = (array) json_decode((string) $event->details, true);
            $user = User::query()->withoutGlobalScopes()->find((string) ($details['account'] ?? ''));
            if ($user === null) {
                continue;
            }
            $change = match ($event->action) {
                'account.disabled' => ['disabled_at' => CarbonImmutable::parse($event->occurred_at, 'UTC')],
                'account.enabled' => ['disabled_at' => null, 'deletion_announced_at' => null],
                'account.role_changed' => ['role' => Role::tryFrom((string) ($details['to'] ?? '')) ?? $user->role],
                // das alte Passwort darf nicht wieder gelten; die Administration setzt den Zugang nochmals zurück
                default => ['password' => AccountService::startPassword(), 'password_changed_at' => null, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null],
            };
            $user->forceFill($change)->save();
        }
    }
}
