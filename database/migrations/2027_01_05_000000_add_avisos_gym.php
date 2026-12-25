<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hora de entrenar de cada rutina (en la zona horaria de quien la guardó) y el último día avisado
        Schema::table('routines', function (Blueprint $table) {
            $table->string('hora', 5)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->string('notified_on', 10)->nullable();
        });
        // Grupos de avisos: se puede apagar cada uno
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('aviso_recordatorios')->default(true);
            $table->boolean('aviso_gym')->default(true);
            $table->unsignedSmallInteger('aviso_gym_min')->default(30);
        });
    }

    public function down(): void
    {
        Schema::table('routines', fn (Blueprint $table) => $table->dropColumn(['hora', 'timezone', 'notified_on']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['aviso_recordatorios', 'aviso_gym', 'aviso_gym_min']));
    }
};
