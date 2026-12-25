<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listas de recordatorios (Personal, Trabajo, Compras…) y pasos dentro de cada recordatorio.
 * Los pasos van en el mismo recordatorio como JSON [{t: texto, d: hecho}]: son pocos y
 * siempre se leen junto con él. Al borrar una lista, sus recordatorios quedan sin lista.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('color', 12)->default('indigo');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('task_list_id')->nullable()->constrained()->nullOnDelete();
            $table->json('steps')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('task_list_id');
            $table->dropColumn('steps');
        });
        Schema::dropIfExists('task_lists');
    }
};
