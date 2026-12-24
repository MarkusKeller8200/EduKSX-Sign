<?php

use App\Enums;
use App\Support\StandardColumns;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Lokale Konten (KONZEPT-ANMELDUNG AN1). Mit einer Anmeldung über OIDC (vor dem Echtbetrieb) verweisen issuer und subject
| auf das Konto beim Anbieter; platform_id ist die Person in EduKSX-Ident.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            StandardColumns::organization($t);
            $t->uuid('platform_id')->nullable()->unique();
            $t->string('issuer', 255)->nullable();
            $t->string('subject', 255)->nullable();
            $t->string('name', 120);
            $t->string('email', 254)->unique();
            $t->string('mobile_number', 30)->nullable();
            $t->string('role', 20);
            $t->string('password', 255)->nullable();
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->integer('two_factor_last_step')->nullable();
            $t->timestamp('password_changed_at')->nullable();
            $t->timestamp('disabled_at')->nullable();
            StandardColumns::trail($t);
            $t->unique(['issuer', 'subject']);
        });
        StrictSchema::harden('users', [
            'users_role_check' => Enums\Role::check('role'),
            'users_name_check' => 'length("name") between 1 and 120',
            'users_email_check' => 'length("email") between 3 and 254',
        ]);
        StrictSchema::comment('users');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
