<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gym:
 * - exercises: ejercicios de cada usuario (Sentadilla, Press banca…).
 * - routines + routine_exercise: rutinas con sus ejercicios, series y repeticiones objetivo.
 * - workouts + workout_sets: cada entreno y las series que se hicieron (peso × repeticiones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('muscle', 20)->default('otro');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('routines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->json('days')->nullable(); // días de la semana: 1 = lunes … 7 = domingo
            $table->timestamps();
        });

        Schema::create('routine_exercise', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedTinyInteger('sets')->default(3);
            $table->string('reps', 10)->default('8-12');
        });

        Schema::create('workouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('routine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'finished_at']);
        });

        Schema::create('workout_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0); // orden del ejercicio dentro del entreno
            $table->decimal('weight', 6, 2)->nullable();          // kg (vacío = peso corporal)
            $table->unsignedSmallInteger('reps')->nullable();
            $table->string('target', 10)->nullable();             // repeticiones objetivo de la rutina
            $table->boolean('done')->default(false);
            $table->timestamps();
            $table->index(['exercise_id', 'done']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sets');
        Schema::dropIfExists('workouts');
        Schema::dropIfExists('routine_exercise');
        Schema::dropIfExists('routines');
        Schema::dropIfExists('exercises');
    }
};
