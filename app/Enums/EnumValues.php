<?php

namespace App\Enums;

/** Hilfen für Enums mit Werten in der Datenbank. */
trait EnumValues
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** CHECK-Regel für die Migration, z. B. `"status" in ('open', 'signed')`. */
    public static function check(string $column): string
    {
        return "\"{$column}\" in ('".implode("', '", self::values())."')";
    }

    /** @return array<string, string> Wert → Bezeichnung für Auswahlfelder */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
