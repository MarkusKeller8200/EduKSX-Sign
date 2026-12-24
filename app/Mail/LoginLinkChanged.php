<?php

namespace App\Mail;

use Illuminate\Contracts\Queue\ShouldQueue;

/** An die Person: Die Verknüpfung mit dem Schulkonto wurde geändert. */
final class LoginLinkChanged extends SignMail implements ShouldQueue
{
    protected function headline(): string
    {
        return 'Ihre Anmeldung bei EduKSX-Sign hat sich geändert';
    }

    protected function paragraphs(): array
    {
        return ['Die Verknüpfung Ihres Kontos mit dem Schulkonto wurde geändert.', 'Fragen dazu und Auskunft gibt die Administration Ihrer Schule.'];
    }
}
