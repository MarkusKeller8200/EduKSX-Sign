<?php

namespace App\Models;

/**
 * Freiwillig gespeicherte sichtbare Unterschrift (SG8). Nur die Person selbst liest sie; ohne Rechtswirkung.
 *
 * @property string $user_id
 * @property string $content Linien oder Name wie App\Pdf\Handwriting, verschlüsselt gespeichert
 */
class SavedSignature extends SignModel
{
    protected $table = 'saved_signatures';

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }
}
