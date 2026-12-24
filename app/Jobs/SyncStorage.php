<?php

namespace App\Jobs;

use App\Models\SyncSetting;
use App\Support\Refused;
use App\Sync\SyncService;
use EduKSX\Core\OrganizationContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Abgleich einer Ablage im Hintergrund; beim nächsten Intervall folgt ohnehin ein neuer Lauf. */
final class SyncStorage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1500;

    public int $uniqueFor = 1800;

    public function __construct(private readonly string $settingId) {}

    public function uniqueId(): string
    {
        return $this->settingId;
    }

    public function handle(SyncService $sync): void
    {
        $setting = SyncSetting::query()->with('user')->where('is_active', true)->find($this->settingId);
        if ($setting === null || ! $setting->user->isActive()) {
            return;
        }
        $previous = OrganizationContext::current();
        OrganizationContext::set($setting->organization_id);
        try {
            $sync->run($setting->user, $setting);
        } catch (Refused) {
            // läuft schon von Hand oder ist ausgeschaltet
        } finally {
            OrganizationContext::set($previous);
        }
    }
}
