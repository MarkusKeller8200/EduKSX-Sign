<?php

namespace App\Enums;

/** Aufgabe einer Person im Signaturprozess. */
enum ParticipantRole: string
{
    use EnumValues;

    case Signer = 'signer';
    case Approver = 'approver';
    case Copy = 'copy';

    public function label(): string
    {
        return match ($this) {
            self::Signer => 'unterschreiben',
            self::Approver => 'genehmigen',
            self::Copy => 'Kopie erhalten',
        };
    }
}
