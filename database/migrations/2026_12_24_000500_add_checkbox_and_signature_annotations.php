<?php

use App\Enums\AnnotationType;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Kästchen und sichtbare Unterschrift als weitere Arten von Einträgen auf einem PDF (SGN-F-04). */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::replaceChecks('document_annotations', ['document_annotations_type_check' => AnnotationType::check('annotation_type')]);
    }

    public function down(): void
    {
        DB::table('document_annotations')->whereIn('annotation_type', ['checkbox', 'signature'])->delete();
        StrictSchema::replaceChecks('document_annotations', [
            'document_annotations_type_check' => '"annotation_type" in (\'text\', \'comment\', \'date\', \'signature_field\', \'checkmark\')',
        ]);
    }
};
