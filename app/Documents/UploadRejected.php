<?php

namespace App\Documents;

use RuntimeException;

/** Datei abgewiesen; die Meldung ist für die Person bestimmt. */
final class UploadRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
