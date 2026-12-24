<?php

namespace App\Processes;

use App\Accounts\DepartedAccounts;
use App\Documents\FileVault;
use App\Enums\CallbackStatus;
use App\Enums\ParticipantRole;
use App\Enums\ProcessStatus;
use App\Jobs\ContinueProcess;
use App\Jobs\SyncStorage;
use App\Models\Seal;
use App\Models\SignatureCallback;
use App\Models\SignatureProcess;
use App\Models\SyncEvent;
use App\Models\SyncSetting;
use App\Support\LocalTime;
use App\Support\Refused;
use Illuminate\Support\Facades\DB;

/** Regelmässige Arbeiten (routes/console.php). */
final class Maintenance
{
    public function __construct(private readonly ProcessService $processes, private readonly FileVault $vault, private readonly DepartedAccounts $departed) {}

    /**
     * Prozesse weiterführen, die auf den Hintergrund warten. Beim Signaturdienst höchstens alle 15 Minuten nachfragen
     * (Grenze des Anbieters, Vertrag `apis/deepsign`).
     */
    public function continueRunning(): int
    {
        $count = 0;
        foreach (SignatureProcess::query()->with('participants')->where('status', ProcessStatus::Running->value)->get() as $process) {
            $waiting = $process->participants->filter->isPending()->isEmpty();
            $poll = $process->provider === 'connectors' && $process->provider_reference !== null && ($process->provider_checked_at === null || $process->provider_checked_at->lessThan(now()->subMinutes(15)));
            // Auftrag an den Signaturdienst nie abgeschickt (z. B. Warteschlange stand still)
            $waiting = $waiting || ($process->provider === 'connectors' && $process->provider_reference === null
                && $process->participants->where('participant_role', ParticipantRole::Approver)->filter->isPending()->isEmpty());
            if ($poll || ($waiting && $process->updated_at->lessThan(now()->subMinutes(5)))) {
                ContinueProcess::dispatch($process->id, $process->organization_id);
                $count++;
            }
        }

        return $count;
    }

    /** Erinnern nach der gewählten Zahl Tage, und am Tag vor der Frist. */
    public function remind(): int
    {
        $count = 0;
        $today = LocalTime::today();
        foreach (SignatureProcess::query()->where('status', ProcessStatus::Running->value)->whereNotNull('sent_at')->get() as $process) {
            $last = $process->reminded_at ?? $process->sent_at;
            $interval = $process->reminder_days !== null && $last !== null && $last->setTimezone(LocalTime::ZONE)->startOfDay()->addDays($process->reminder_days)->lessThanOrEqualTo($today);
            $tomorrow = $process->due_on !== null && $process->due_on->toDateString() === $today->addDay()->toDateString();
            if ($interval || $tomorrow) {
                try {
                    $this->processes->remind($process);
                    $count++;
                } catch (Refused) {
                    // heute schon von Hand erinnert
                }
            }
        }

        return $count;
    }

    public function sync(): int
    {
        $count = 0;
        foreach (SyncSetting::query()->where('is_active', true)->with('user')->get() as $setting) {
            if ($setting->user->isActive() && ($setting->last_synced_at === null || $setting->last_synced_at->addMinutes($setting->interval_minutes)->isPast())) {
                SyncStorage::dispatch($setting->id);
                $count++;
            }
        }

        return $count;
    }

    /** Verfallene Prozesse beenden und nach Fristen aufräumen. */
    public function prune(): void
    {
        $limit = LocalTime::today()->subDays((int) config('sign.retention.expire_after_due_days'))->toDateString();
        foreach (SignatureProcess::query()->where('status', ProcessStatus::Running->value)->whereNotNull('due_on')->where('due_on', '<', $limit)->pluck('id') as $id) {
            DB::transaction(function () use ($id): void {
                $process = SignatureProcess::query()->lockForUpdate()->whereKey($id)->first();
                if ($process !== null && $process->isRunning() && $process->participants->filter->isPending()->isNotEmpty()) {
                    ProcessLog::add($process, 'expired', 'Verfallen: Die Frist ist seit '.config('sign.retention.expire_after_due_days').' Tagen vorbei.');
                    $this->processes->close($process, ProcessStatus::Expired);
                }
            });
        }
        // Dateien aus Modulen sind nur zwischengespeichert; der Nachweis (Protokoll, Prüfsumme) bleibt
        $old = SignatureProcess::query()->whereNotNull('source_module')->where('completed_at', '<', now()->subDays((int) config('sign.retention.module_process_days')))
            ->where(fn ($q) => $q->whereNotNull('work_storage_key')->orWhereNotNull('result_storage_key'))->get();
        foreach ($old as $process) {
            $keys = [$process->work_storage_key, $process->result_storage_key];
            $process->fill(['work_storage_key' => null, 'result_storage_key' => null])->save();
            array_map($this->vault->delete(...), $keys);
        }
        $this->pruneEvidence();
        $this->departed->run();
        SyncEvent::query()->where('occurred_at', '<', now()->subDays((int) config('sign.retention.sync_event_days')))->delete();
        SignatureCallback::query()->where('status', '<>', CallbackStatus::Pending->value)->where('updated_at', '<', now()->subDays((int) config('sign.retention.callback_days')))->delete();
    }

    /** Nachweise nach Ablauf der Frist löschen (Issue 16). Dokumente in persönlichen Ablagen bleiben davon unberührt. */
    private function pruneEvidence(): void
    {
        $years = (int) config('sign.retention.evidence_years');
        if ($years < 1) {
            return;
        }
        $limit = now()->subYears($years);
        SignatureProcess::query()->whereNotIn('status', [ProcessStatus::Draft->value, ProcessStatus::Running->value])->where('completed_at', '<', $limit)
            ->eachById(function (SignatureProcess $process): void {
                $keys = [$process->work_storage_key, $process->result_storage_key];
                $process->delete();
                array_map($this->vault->delete(...), $keys);
            }, 100);
        Seal::query()->where('sealed_at', '<', $limit)->eachById(fn (Seal $seal): ?bool => $seal->delete(), 100);
    }
}
