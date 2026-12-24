<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/** Standardspalten nach DB-Standard A3a, damit jede Migration dieselben setzt. */
final class StandardColumns
{
    /** Kopf einer Tabelle der persönlichen Ablage: Schlüssel, Organisation, besitzende Person. */
    public static function personal(Blueprint $t): void
    {
        self::organization($t);
        $t->uuid('user_id');
        $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        $t->index('user_id');
    }

    /** Kopf einer Tabelle der Organisation. */
    public static function organization(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->uuid('organization_id')->index();
    }

    /** Schluss: wer und wann, Bearbeitungsstand. */
    public static function trail(Blueprint $t, bool $immutable = false): void
    {
        $t->timestamp('created_at');
        $t->uuid('created_by_id')->nullable();
        $t->timestamp('updated_at');
        $t->uuid('updated_by_id')->nullable();
        if (! $immutable) {
            $t->integer('lock_version')->default(1);
        }
    }

    /** Kopf eines Protokolls (nur anfügen): fortlaufende Nummer, Ereignis-ID, Zeitpunkt. */
    public static function log(Blueprint $t): void
    {
        $t->id();
        $t->uuid('event_id')->unique();
        $t->uuid('organization_id')->index();
        $t->timestamp('occurred_at');
    }
}
