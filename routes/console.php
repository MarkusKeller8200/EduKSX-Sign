<?php

use App\Models\SyncSetting;
use App\Modules\Callbacks;
use App\Processes\Maintenance;
use Illuminate\Support\Facades\Schedule;

// Zeitplan des Moduls; die Aufgaben von eduksx/core kommen dazu (config/eduksx.php «schedule»)
Schedule::call(fn () => Callbacks::deliverDue())->everyMinute()->name('sign-callbacks')->withoutOverlapping(10);
Schedule::call(fn (Maintenance $m) => $m->continueRunning())->everyFiveMinutes()->name('sign-continue')->withoutOverlapping(30);
Schedule::call(fn (Maintenance $m) => $m->sync())->everyFiveMinutes()->name('sign-sync')->withoutOverlapping(60)->when(fn (): bool => SyncSetting::query()->where('is_active', true)->exists());
Schedule::call(fn (Maintenance $m) => $m->remind())->dailyAt('07:15')->timezone('Europe/Zurich')->name('sign-reminders');
Schedule::command('eduksx:sicherung --ausloeser=scheduled')->dailyAt('02:00')->timezone('Europe/Zurich')->name('sign-backup')->withoutOverlapping()->when(fn (): bool => (string) config('eduksx.backups.public_key') !== '');
Schedule::call(fn (Maintenance $m) => $m->prune())->dailyAt('03:15')->timezone('Europe/Zurich')->name('sign-prune')->withoutOverlapping();
