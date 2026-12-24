<?php

use App\Enums;
use App\Support\StandardColumns;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Persönliche Arbeitsablage (SG3): Ordner, Dokumente, Versionen und Anmerkungen. Die Inhalte liegen verschlüsselt im
| Objektspeicher, hier stehen nur Angaben dazu.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->uuid('parent_id')->nullable()->index();
            $t->string('name', 150);
            $t->string('system_folder', 40)->nullable();
            StandardColumns::trail($t);
        });
        StrictSchema::harden('folders', [
            'folders_name_check' => 'length("name") between 1 and 150',
            'folders_system_folder_check' => '"system_folder" is null or '.Enums\SystemFolder::check('system_folder'),
            'folders_parent_check' => '"parent_id" is null or "parent_id" <> "id"',
        ]);
        DB::statement('create unique index folders_user_parent_name_unique on folders (user_id, coalesce(cast(parent_id as text), \'\'), name)');
        DB::statement('create unique index folders_user_system_unique on folders (user_id, system_folder) where system_folder is not null');

        Schema::create('documents', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->uuid('folder_id')->nullable();
            $t->foreign('folder_id')->references('id')->on('folders')->restrictOnDelete();
            $t->index('folder_id');
            $t->string('name', 200);
            $t->string('document_type', 10);
            $t->string('mime_type', 150);
            $t->bigInteger('size_bytes');
            $t->string('status', 12)->default('editable');
            $t->uuid('derived_from_id')->nullable()->index();
            $t->string('derivation', 12)->nullable();
            $t->string('sync_status', 12)->default('pending');
            $t->integer('current_version')->default(1);
            $t->timestamp('content_changed_at');
            StandardColumns::trail($t);
        });
        StrictSchema::harden('documents', [
            'documents_name_check' => 'length("name") between 1 and 200',
            'documents_document_type_check' => Enums\DocumentType::check('document_type'),
            'documents_status_check' => Enums\DocumentStatus::check('status'),
            'documents_derivation_check' => '"derivation" is null or '.Enums\Derivation::check('derivation'),
            'documents_sync_status_check' => Enums\SyncStatus::check('sync_status'),
            'documents_size_check' => '"size_bytes" >= 0',
            'documents_version_check' => '"current_version" >= 1',
        ]);
        DB::statement('create unique index documents_user_folder_name_unique on documents (user_id, coalesce(cast(folder_id as text), \'\'), name)');

        Schema::create('document_versions', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->uuid('document_id');
            $t->foreign('document_id')->references('id')->on('documents')->cascadeOnDelete();
            $t->integer('version_number');
            $t->string('storage_key', 200)->unique();
            $t->string('sha256', 64)->index();
            $t->bigInteger('size_bytes');
            $t->string('mime_type', 150);
            $t->integer('page_count')->nullable();
            $t->string('pdfa_level', 20)->nullable();
            $t->string('origin', 12);
            StandardColumns::trail($t, immutable: true);
            $t->unique(['document_id', 'version_number']);
        });
        StrictSchema::harden('document_versions', [
            'document_versions_sha256_check' => 'length("sha256") = 64',
            'document_versions_origin_check' => Enums\VersionOrigin::check('origin'),
            'document_versions_number_check' => '"version_number" >= 1',
        ]);

        Schema::create('document_annotations', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->uuid('document_id');
            $t->foreign('document_id')->references('id')->on('documents')->cascadeOnDelete();
            $t->index('document_id');
            $t->string('annotation_type', 20);
            $t->integer('page_index');
            $t->double('x_percent');
            $t->double('y_percent');
            $t->double('width_percent');
            $t->double('height_percent');
            $t->text('content')->nullable();
            StandardColumns::trail($t);
        });
        StrictSchema::harden('document_annotations', [
            'document_annotations_type_check' => Enums\AnnotationType::check('annotation_type'),
            'document_annotations_page_check' => '"page_index" >= 0',
            'document_annotations_position_check' => '"x_percent" between 0 and 100 and "y_percent" between 0 and 100 and "width_percent" > 0 and "width_percent" <= 100 and "height_percent" > 0 and "height_percent" <= 100',
        ]);

        // Zugriff auf eine fremde Ablage nur mit Begründung und befristet (SGN-NF-03, SGN-P-06)
        Schema::create('storage_access_grants', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('owner_id');
            $t->foreign('owner_id')->references('id')->on('users')->cascadeOnDelete();
            $t->index('owner_id');
            $t->uuid('grantee_id')->index();
            $t->string('grantee_name', 120);
            $t->string('reason', 500);
            $t->timestamp('expires_at');
            $t->timestamp('ended_at')->nullable();
            StandardColumns::trail($t);
        });
        StrictSchema::harden('storage_access_grants', [
            'storage_access_grants_reason_check' => 'length("reason") between 10 and 500',
            'storage_access_grants_other_check' => '"owner_id" <> "grantee_id"',
        ]);
        foreach (['folders', 'documents', 'document_versions', 'document_annotations', 'storage_access_grants'] as $table) {
            StrictSchema::comment($table);
        }
    }

    public function down(): void
    {
        foreach (['storage_access_grants', 'document_annotations', 'document_versions', 'documents', 'folders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
