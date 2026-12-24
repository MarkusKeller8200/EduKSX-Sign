<?php

namespace App\Models;

/**
 * Unterschriftsfeld einer Person, Lage in Prozent der Seite.
 *
 * @property string $signature_process_id
 * @property string $participant_id
 * @property int $page_index
 * @property float $x_percent
 * @property float $y_percent
 * @property float $width_percent
 * @property float $height_percent
 * @property string|null $placeholder
 */
class SignatureProcessField extends SignModel
{
    protected $table = 'signature_process_fields';

    protected function casts(): array
    {
        return [
            'page_index' => 'integer',
            'x_percent' => 'float',
            'y_percent' => 'float',
            'width_percent' => 'float',
            'height_percent' => 'float',
        ];
    }
}
