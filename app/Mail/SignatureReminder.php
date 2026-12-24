<?php

namespace App\Mail;

final class SignatureReminder extends SignatureRequested
{
    protected function headline(): string
    {
        return 'Erinnerung: '.parent::headline();
    }
}
