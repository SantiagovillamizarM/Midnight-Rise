<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Perfil personalizable: @usuario, frase, portada y foto propia. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 20)->nullable()->unique();
            $table->string('bio', 160)->nullable();
            $table->string('cover', 20)->nullable();
            $table->string('photo', 80)->nullable(); // archivo en perfil/{id}; "ninguna" = sin foto
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'bio', 'cover', 'photo']);
        });
    }
};
