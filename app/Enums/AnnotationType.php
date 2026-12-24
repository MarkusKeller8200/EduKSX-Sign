<?php

namespace App\Enums;

/** Anmerkung auf einem PDF. */
enum AnnotationType: string
{
    use EnumValues;

    case Text = 'text';
    case Comment = 'comment';
    case Date = 'date';
    case SignatureField = 'signature_field';
    case Checkmark = 'checkmark';
    case Checkbox = 'checkbox';
    /** sichtbares Zeichen ohne geprüfte Identität, kein Ersatz für den Signaturprozess */
    case Signature = 'signature';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Comment => 'Kommentar',
            self::Date => 'Datum',
            self::SignatureField => 'Unterschriftsfeld',
            self::Checkmark => 'Haken',
            self::Checkbox => 'Kästchen',
            self::Signature => 'Unterschrift',
        };
    }
}
