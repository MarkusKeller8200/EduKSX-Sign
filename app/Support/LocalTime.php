<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Ortszeit der Schule für Fristen und Anzeigen; gespeichert wird in UTC. */
final class LocalTime
{
    public const ZONE = 'Europe/Zurich';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->startOfDay();
    }

    public static function format(DateTimeInterface $time, string $format = 'd.m.Y H:i'): string
    {
        return CarbonImmutable::instance($time)->setTimezone(self::ZONE)->format($format);
    }

    /** Zeitstempel für die API: ISO 8601 in UTC mit «Z». */
    public static function iso(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : CarbonImmutable::instance($time)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
