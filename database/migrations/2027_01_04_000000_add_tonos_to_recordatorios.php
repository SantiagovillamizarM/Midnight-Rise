<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cómo suenan los recordatorios: tono elegido (o uno propio subido) y si por defecto suena o solo notifica
        Schema::table('users', function (Blueprint $table) {
            $table->string('rec_tono', 20)->default('campana');
            $table->string('rec_tono_archivo')->nullable();
            $table->string('rec_tono_nombre', 80)->nullable();
            $table->boolean('rec_alarma')->default(true);
        });
        // null = lo que diga la preferencia del usuario
        Schema::table('tasks', function (Blueprint $table) {
            $table->boolean('alarm')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('alarm'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['rec_tono', 'rec_tono_archivo', 'rec_tono_nombre', 'rec_alarma']));
    }
};
