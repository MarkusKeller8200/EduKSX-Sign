<?php

namespace App\Models;

use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use EduKSX\Core\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Gemeinsame Regeln der Fachmodelle: UUID v7, Mandant, wer hat angelegt bzw. geändert, Historie und optimistisches
 * Sperren. Der Mandant filtert jede Abfrage, sobald er gesetzt ist (Middleware nach der Anmeldung bzw. Token); ein
 * Datensatz einer anderen Organisation lässt sich dann weder lesen noch anlegen.
 */
trait FollowsSignRules
{
    use HasUuids, OptimisticLocking, RecordsDataChanges;

    protected static function bootFollowsSignRules(): void
    {
        static::addGlobalScope('organization', function (Builder $query): void {
            $organization = OrganizationContext::current();
            if ($organization !== null) {
                $query->where($query->getModel()->qualifyColumn('organization_id'), $organization);
            }
        });
        static::creating(function (Model $model): void {
            $organization = OrganizationContext::current();
            $own = (string) ($model->getAttribute('organization_id') ?? $organization);
            if ($own === '' || ($organization !== null && $own !== $organization)) {
                throw new LogicException('Datensatz ohne oder mit fremder Organisation.');
            }
            $model->setAttribute('organization_id', $own);
            $person = self::person();
            $model->setAttribute('created_by_id', $model->getAttribute('created_by_id') ?? $person);
            $model->setAttribute('updated_by_id', $person);
        });
        static::updating(function (Model $model): void {
            $model->setAttribute('updated_by_id', self::person());
        });
    }

    private static function person(): ?string
    {
        $id = Auth::id();

        return is_string($id) ? $id : null;
    }
}
