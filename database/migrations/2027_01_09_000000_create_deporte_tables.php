<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deporte: sesiones (entrenos y partidos, hechos o agendados), deportes propios y metas semanales.
 * Fecha y hora se guardan como las eligió la persona, con su zona horaria.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('kind', 20); // distancia | equipo | generico
            $table->timestamps();
        });

        Schema::create('sport_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('sport', 40); // clave del catálogo o "u{id}" para los propios
            $table->string('title')->nullable();
            $table->date('date');
            $table->string('time', 5)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            // Deportes de equipo
            $table->boolean('is_match')->default(false);
            $table->string('opponent', 80)->nullable();
            $table->unsignedSmallInteger('score_for')->nullable();
            $table->unsignedSmallInteger('score_against')->nullable();
            $table->unsignedSmallInteger('goals')->nullable();
            $table->unsignedSmallInteger('assists')->nullable();
            $table->unsignedSmallInteger('minutes_played')->nullable();
            $table->string('position', 40)->nullable();
            // Vueltas del cronómetro (segundos de cada una)
            $table->json('laps')->nullable();
            $table->text('notes')->nullable();
            // Agendada (todavía no se hace) y su aviso
            $table->boolean('planned')->default(false);
            $table->unsignedInteger('remind_minutes')->nullable();
            $table->timestamp('notified_for')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::create('sport_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 20); // sesiones | minutos | km
            $table->string('sport', 40)->nullable(); // null = todos los deportes
            $table->unsignedInteger('target');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sport_goals');
        Schema::dropIfExists('sport_sessions');
        Schema::dropIfExists('user_sports');
    }
};
