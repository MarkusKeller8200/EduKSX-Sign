<?php

namespace App\Mail;

/** Bestätigungscode; wird sofort versendet, nie über die Warteschlange. */
final class SigningCode extends SignMail
{
    public function __construct(private readonly string $code, private readonly int $minutes) {}

    protected function headline(): string
    {
        return 'Ihr Code für die Unterschrift';
    }

    protected function paragraphs(): array
    {
        return ['Code: '.$this->code, "Er gilt {$this->minutes} Minuten. Haben Sie keinen Code angefordert, ändern Sie bitte Ihr Passwort."];
    }
}
