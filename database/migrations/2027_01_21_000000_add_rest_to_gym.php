<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Descanso propio de cada ejercicio, en segundos (null = el de siempre). En el entreno lo llevan
 * todas las series del ejercicio, igual que la superserie.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['routine_exercise', 'workout_sets'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->unsignedSmallInteger('rest')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['routine_exercise', 'workout_sets'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn('rest'));
        }
    }
};
