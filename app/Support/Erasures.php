<?php

namespace App\Support;

use App\Models\Document;
use App\Models\SavedSignature;
use App\Models\Seal;
use App\Models\SignatureProcess;
use App\Models\User;
use EduKSX\Core\Erasure\ErasureRegister;
use Illuminate\Database\Eloquent\Model;

/**
 * Endgültige Löschungen im Löschregister von eduksx/core festhalten, damit eine zurückgespielte Sicherung sie nicht
 * wieder aufleben lässt (DB-Standard B3, SGN-G-14). Ohne EDUKSX_ERASURE_KEY geschieht nichts.
 */
final class Erasures
{
    private const REASONS = [
        User::class => ['account', 'retention'],
        Document::class => ['document', 'request'],
        SavedSignature::class => ['saved_signature', 'request'],
        SignatureProcess::class => ['signature_process', 'retention'],
        Seal::class => ['seal', 'retention'],
    ];

    public static function register(): void
    {
        // Reihenfolge: Dokumente vor dem Konto, weil Ordner erst ohne Dokumente verschwinden dürfen
        ErasureRegister::targets('account', ['documents.user_id', 'identity_links.account_id', 'users.id']);
        ErasureRegister::targets('document', ['documents.id']);
        ErasureRegister::targets('saved_signature', ['saved_signatures.id']);
        ErasureRegister::targets('signature_process', ['signature_processes.id']);
        ErasureRegister::targets('seal', ['seals.id']);
        foreach (self::REASONS as $model => [$kind, $reason]) {
            $model::deleted(function (Model $deleted) use ($kind, $reason): void {
                if (ErasureRegister::enabled()) {
                    ErasureRegister::record($kind, (string) $deleted->getKey(), $reason);
                }
            });
        }
    }
}
