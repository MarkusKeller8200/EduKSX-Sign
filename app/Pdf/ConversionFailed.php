<?php

namespace App\Pdf;

use RuntimeException;

/** Umwandlung nicht möglich: fester Code und ein Satz für die Person, nie die Ausgabe des Werkzeugs. */
final class ConversionFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
