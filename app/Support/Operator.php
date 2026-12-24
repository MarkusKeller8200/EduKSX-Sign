<?php

namespace App\Support;

use EduKSX\Core\Settings\Settings;

/** Angaben zur Betreiberin (Schule) aus der Administration, für Impressum und Datenschutz. */
final class Operator
{
    public const FIELDS = ['name', 'address', 'contact', 'privacy_contact'];

    /** @return array<string, string> */
    public static function data(): array
    {
        $settings = app(Settings::class);
        $data = [];
        foreach (self::FIELDS as $field) {
            $data[$field] = $settings->string('operator.'.$field);
        }

        return $data;
    }
}
