<?php

namespace App\Support;

use App\Enums\SealLevel;
use App\Enums\SignatureLevel;
use RuntimeException;

/** Welche Dienste sind eingerichtet? Testdienste gibt es in Produktion nie, auch nicht bei falscher Einstellung. */
final class Drivers
{
    public static function signature(): string
    {
        return self::driver('signature', ['off', 'fake', 'connectors']);
    }

    public static function seal(): string
    {
        return self::driver('seal', ['off', 'fake', 'connectors']);
    }

    public static function sync(): string
    {
        return self::driver('sync', ['off', 'fake']);
    }

    /** @return list<string> wählbare Signaturstufen */
    public static function signatureLevels(): array
    {
        return match (self::signature()) {
            'fake' => SignatureLevel::values(),
            'connectors' => array_values(array_intersect(SignatureLevel::values(), (array) config('sign.signature.levels'))),
            default => [],
        };
    }

    /** @return list<string> wählbare Stufen des Siegels; ein echtes Zertifikat hat genau eine */
    public static function sealLevels(): array
    {
        return match (self::seal()) {
            'fake' => SealLevel::values(),
            'connectors' => [SealLevel::from((string) config('sign.seal.level'))->value],
            default => [],
        };
    }

    /** @param  list<string>  $known */
    private static function driver(string $service, array $known): string
    {
        $driver = (string) config("sign.{$service}.driver");
        if (! in_array($driver, $known, true)) {
            throw new RuntimeException("sign.{$service}.driver: ".implode(', ', $known).'.');
        }

        return $driver === 'fake' && app()->isProduction() ? 'off' : $driver;
    }
}
