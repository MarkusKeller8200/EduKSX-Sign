<?php

namespace App\Models;

use App\Enums;

/**
 * Anmerkung auf einem PDF, Lage in Prozent der Seite.
 *
 * @property string $user_id
 * @property string $document_id
 * @property Enums\AnnotationType $annotation_type
 * @property int $page_index
 * @property float $x_percent
 * @property float $y_percent
 * @property float $width_percent
 * @property float $height_percent
 * @property string|null $content
 */
class DocumentAnnotation extends SignModel
{
    protected $table = 'document_annotations';

    protected function casts(): array
    {
        return [
            'annotation_type' => Enums\AnnotationType::class,
            'page_index' => 'integer',
            'x_percent' => 'float',
            'y_percent' => 'float',
            'width_percent' => 'float',
            'height_percent' => 'float',
        ];
    }
}
