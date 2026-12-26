<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eventos del calendario. Las fechas y horas se guardan tal cual las eligió la persona, en su
 * zona horaria (columna timezone), para que "todos los lunes a las 3 p. m." siga siendo así
 * aunque cambie el horario de verano.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->string('location')->nullable();
            $table->string('color', 20)->default('indigo');
            $table->boolean('all_day')->default(false);
            $table->date('start_date');
            $table->string('start_time', 5)->nullable();
            $table->date('end_date');
            $table->string('end_time', 5)->nullable();
            $table->string('repeat', 20)->nullable();
            $table->date('repeat_until')->nullable();
            // Minutos antes de empezar para avisar (null = sin aviso; en los de todo el día, antes de las 8:00)
            $table->unsignedInteger('remind_minutes')->nullable();
            $table->boolean('alarm')->default(true);
            $table->boolean('important')->default(false);
            $table->string('timezone', 64)->nullable();
            // Inicio (UTC) de la última vez que se avisó, para no repetir
            $table->timestamp('notified_for')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
