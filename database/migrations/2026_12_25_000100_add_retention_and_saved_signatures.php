<?php

use App\Support\StandardColumns;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Löschung nach dem Austritt mit Ankündigung (SGN-P-07) und freiwillig gespeicherte sichtbare Unterschrift (SG8). Der
| Inhalt der Unterschrift ist mit dem Schlüssel der Anwendung verschlüsselt. `is_emergency`: Notfallkonto für den Ausfall des Schulkontos (SGN-G-05).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestamp('deletion_announced_at')->nullable();
            $t->boolean('is_emergency')->default(false);
        }, ['is_emergency' => ['users_is_emergency_check', '"is_emergency" in (false, true)']]);
        Schema::create('saved_signatures', function (Blueprint $t) {
            StandardColumns::personal($t);
            $t->text('content');
            StandardColumns::trail($t);
            $t->unique('user_id');
        });
        StrictSchema::harden('saved_signatures', ['saved_signatures_content_check' => 'length("content") >= 1']);
        StrictSchema::comment('users');
        StrictSchema::comment('saved_signatures');
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_signatures');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['deletion_announced_at', 'is_emergency']));
    }
};
