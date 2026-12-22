<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfil del gym: lo que la app necesita saber de la persona para aconsejarla bien
 * (edad, cuerpo, experiencia, objetivo, tiempo y limitaciones). El peso va en body_weights.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('gym_birthdate')->nullable();
            $table->string('gym_sex', 10)->nullable();
            $table->unsignedSmallInteger('gym_height')->nullable(); // cm
            $table->string('gym_level', 12)->nullable();
            $table->string('gym_objective', 12)->nullable();
            $table->unsignedSmallInteger('gym_minutes')->nullable(); // por sesión
            $table->json('gym_limits')->nullable();
            $table->timestamp('gym_profile_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['gym_birthdate', 'gym_sex', 'gym_height', 'gym_level', 'gym_objective', 'gym_minutes', 'gym_limits', 'gym_profile_at']);
        });
    }
};
