<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** Nachweise und Versionen: anlegen und löschen, nie ändern (ohne lock_version, DB-Standard A3a). */
abstract class ImmutableSignModel extends SignModel
{
    protected $attributes = [];

    protected function performUpdate(Builder $query): bool
    {
        throw new LogicException(static::class.' ist unveränderlich.');
    }
}
