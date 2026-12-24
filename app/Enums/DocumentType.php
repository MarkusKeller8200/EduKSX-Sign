<?php

namespace App\Enums;

/** Typ eines Dokuments: bestimmt Anzeige und Werkzeuge. */
enum DocumentType: string
{
    use EnumValues;

    case Pdf = 'pdf';
    case Word = 'word';
    case Excel = 'excel';
    case Image = 'image';
    case Text = 'text';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Pdf => 'PDF',
            self::Word => 'Word',
            self::Excel => 'Excel',
            self::Image => 'Bild',
            self::Text => 'Text',
            self::Other => 'Andere',
        };
    }
}
