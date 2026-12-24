<?php

namespace App\Mail;

use Illuminate\Contracts\Queue\ShouldQueue;

/** An die Administration: gesperrte Konten werden bald gelöscht. Ohne Namen, die stehen nur in der Anwendung. */
final class AccountDeletionAnnounced extends SignMail implements ShouldQueue
{
    public function __construct(private readonly int $accounts, private readonly string $date) {}

    protected function headline(): string
    {
        return $this->accounts === 1 ? 'Ein gesperrtes Konto wird bald gelöscht' : $this->accounts.' gesperrte Konten werden bald gelöscht';
    }

    protected function paragraphs(): array
    {
        return [
            'Die Löschung mit der ganzen Ablage beginnt frühestens am '.$this->date.'.',
            'Prüfen Sie vorher, welche Dokumente in ein Personaldossier oder Archiv gehören. Wer das Konto entsperrt, hält die Löschung auf.',
        ];
    }

    protected function action(): array
    {
        return ['label' => 'Konten öffnen', 'url' => url('/admin/konten')];
    }
}
