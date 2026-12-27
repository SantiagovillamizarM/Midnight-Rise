<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Perfil estilo Discord: pronombres, estado, portada propia y estilo (tema, decoración, efecto, nombre). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pronouns', 30)->nullable();
            $table->string('status_emoji', 16)->nullable();
            $table->string('status_text', 80)->nullable();
            $table->string('banner', 80)->nullable(); // archivo en perfil/{id}
            $table->json('profile_style')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pronouns', 'status_emoji', 'status_text', 'banner', 'profile_style']);
        });
    }
};
