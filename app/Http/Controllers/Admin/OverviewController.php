<?php

namespace App\Http\Controllers\Admin;

use App\Documents\VirusScanner;
use App\Models\Document;
use App\Models\SignatureCallback;
use App\Models\SignatureProcess;
use App\Models\User;
use App\Support\AppVersion;
use App\Support\Drivers;
use EduKSX\Core\Platform\Health;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Administration › Übersicht: Stand der Dienste und Zahlen, keine Inhalte und keine rohen Protokolle. */
final class OverviewController
{
    public function __invoke(VirusScanner $scanner): Response
    {
        return Inertia::render('admin/overview', [
            'services' => [
                ['name' => 'Signaturdienst', 'state' => Drivers::signature()], ['name' => 'Siegel der Organisation', 'state' => Drivers::seal()],
                ['name' => 'Abgleich mit OneDrive', 'state' => Drivers::sync()], ['name' => 'Virenprüfung', 'state' => $scanner->active() ? 'on' : 'off'],
            ],
            'health' => Health::check()->toArray(),
            'numbers' => [
                ['label' => 'Aktive Konten', 'value' => User::query()->whereNull('disabled_at')->count()], ['label' => 'Dokumente', 'value' => Document::query()->count()],
                ['label' => 'Laufende Prozesse', 'value' => SignatureProcess::query()->where('status', 'running')->count()],
                ['label' => 'Nicht zugestellte Rückmeldungen', 'value' => SignatureCallback::query()->where('status', 'failed')->count()],
                ['label' => 'Fehlgeschlagene Aufträge', 'value' => DB::table('failed_jobs')->count()],
            ],
            'version' => AppVersion::release(), 'environment' => app()->environment(),
        ]);
    }
}
