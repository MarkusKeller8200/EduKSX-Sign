<?php

namespace App\Mail;

use Illuminate\Contracts\Queue\ShouldQueue;

/** An die Administration: Ereignis rund um die Anmeldung, ohne Namen (Einzelheiten im Sicherheitsprotokoll). */
final class LoginNotice extends SignMail implements ShouldQueue
{
    /** @param  list<string>  $lines */
    public function __construct(private readonly string $title, private readonly array $lines) {}

    protected function headline(): string
    {
        return $this->title;
    }

    protected function paragraphs(): array
    {
        return $this->lines;
    }

    protected function action(): array
    {
        return ['label' => 'Anmeldung verwalten', 'url' => url('/admin/anmeldung')];
    }
}
