<?php

namespace App\Console\Commands;

use App\Accounts\AccountService;
use App\Documents\DocumentService;
use App\Documents\WorkFiles;
use App\Enums\Role;
use App\Models\Folder;
use App\Models\User;
use App\Pdf\Overlay;
use EduKSX\Core\OrganizationContext;
use Illuminate\Console\Command;

/** Erfundene Personen und Dokumente zum Ausprobieren; nur in local. */
class DemoData extends Command
{
    protected $signature = 'sign:testdaten {--neue-passwoerter : Bestehende Testkonten zurücksetzen (Startpasswort neu, zweiter Faktor weg)}';

    protected $description = 'Erfundene Konten und Dokumente anlegen (nur in der Umgebung local)';

    private const PEOPLE = [
        ['Alex Beispiel', 'admin@schule.example', Role::Admin], ['Kim Muster', 'verwaltung@schule.example', Role::SealOfficer], ['Robin Testperson', 'lehrperson@schule.example', Role::Staff],
    ];

    public function handle(AccountService $accounts, DocumentService $documents, Overlay $overlay): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Testdaten gibt es nur in der Umgebung local.');

            return self::FAILURE;
        }
        $organization = (string) config('sign.organization_id');
        OrganizationContext::set($organization);
        $rows = [];
        foreach (self::PEOPLE as [$name, $email, $role]) {
            $existing = User::query()->where('email', $email)->first();
            if ($existing !== null) {
                $rows[] = [$email, $role->label(), $this->option('neue-passwoerter') ? $accounts->resetAccess($existing) : '(besteht schon)'];

                continue;
            }
            ['user' => $user, 'password' => $password] = $accounts->create($organization, $name, $email, $role);
            WorkFiles::run(function (WorkFiles $work) use ($user, $documents, $overlay): void {
                $folder = Folder::query()->where('user_id', $user->id)->where('name', 'Verträge')->value('id');
                $pdf = $overlay->protocol('Pensenvereinbarung (Beispiel)', [
                    ['label' => 'Person', 'value' => 'erfunden'], ['label' => 'Pensum', 'value' => '80 %'], ['label' => 'Schuljahr', 'value' => '2026/27'],
                    // Platz über dem Platzhalter, dort steht danach die Unterschrift
                    ['label' => ' ', 'value' => ' '], ['label' => ' ', 'value' => ' '], ['label' => ' ', 'value' => ' '], ['label' => 'Unterschrift', 'value' => '#sign#1#'],
                ], [['time' => 'Hinweis', 'text' => 'Beispieldokument ohne echte Angaben.']], []);
                $documents->upload($user, $folder, $work->write('beispiel.pdf', $pdf), 'Pensenvereinbarung.pdf');
            });
            $rows[] = [$email, $role->label(), $password];
        }
        $this->table(['Konto', 'Rolle', 'Startpasswort'], $rows);

        return self::SUCCESS;
    }
}
