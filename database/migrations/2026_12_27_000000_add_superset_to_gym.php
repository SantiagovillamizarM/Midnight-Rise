<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Superseries: un ejercicio va "en superserie con el de arriba" (se alternan sin descanso).
 * Los ejercicios seguidos marcados así forman un grupo. En el entreno lo llevan todas las
 * series del ejercicio (todas las de una misma posición tienen el mismo valor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routine_exercise', function (Blueprint $table) {
            $table->boolean('superset')->default(false);
        });
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->boolean('superset')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('routine_exercise', function (Blueprint $table) {
            $table->dropColumn('superset');
        });
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->dropColumn('superset');
        });
    }
};
