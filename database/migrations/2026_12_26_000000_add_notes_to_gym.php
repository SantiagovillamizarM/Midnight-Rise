<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notas del gym:
 * - workouts.note: cómo fue el entreno ("dormí mal", "con dolor de rodilla").
 * - workouts.exercise_notes: nota de cada ejercicio en ese entreno, por posición ({"0": "me dolió el hombro"}).
 * - exercises.note: nota fija del ejercicio, se ve siempre ("asiento en 4, agarre ancho").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->text('note')->nullable();
            $table->json('exercise_notes')->nullable();
        });
        Schema::table('exercises', function (Blueprint $table) {
            $table->string('note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->dropColumn(['note', 'exercise_notes']);
        });
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
