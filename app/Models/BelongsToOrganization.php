<?php

namespace App\Models;

use EduKSX\Core\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;

/** Jede Abfrage nur im gesetzten Mandanten (DB-Standard B1), auch bei Protokollen ohne die übrigen Regeln. */
trait BelongsToOrganization
{
    protected static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query): void {
            $organization = OrganizationContext::current();
            if ($organization !== null) {
                $query->where($query->getModel()->qualifyColumn('organization_id'), $organization);
            }
        });
    }
}
