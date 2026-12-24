<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fachmodell mit den Standardspalten nach DB-Standard A3a.
 *
 * @property string $id
 * @property string $organization_id
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property string|null $created_by_id
 */
abstract class SignModel extends Model
{
    use FollowsSignRules;

    /** Neue Datensätze kennen ihren Bearbeitungsstand sofort (Vorgabe der Datenbank). */
    protected $attributes = ['lock_version' => 1];

    protected $guarded = [];
}
