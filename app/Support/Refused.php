<?php

namespace App\Support;

use RuntimeException;

/**
 * Fachliche Regel verletzt, z. B. Dokument gesperrt. Die API antwortet mit problem+json (bootstrap/app.php), die Meldung
 * ist für die Person bestimmt.
 */
final class Refused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }

    public static function locked(): self
    {
        return new self('document_locked', 'Das Dokument ist gesperrt. Zum Bearbeiten bitte eine Kopie anlegen.');
    }
}
