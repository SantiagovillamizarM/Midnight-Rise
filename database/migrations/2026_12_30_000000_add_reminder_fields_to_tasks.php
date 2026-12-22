<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorios de verdad: fecha (con o sin hora), repetir, nota, importante.
 * due_at se guarda en UTC; timezone es la zona del usuario al guardarlo (para repetir
 * y avisar a la hora local correcta). Sin hora (all_day) = durante todo ese día.
 * repeat_from es la fecha que eligió el usuario: de ahí se cuentan las repeticiones
 * (así "cada mes el 31" no se vuelve 28 para siempre después de febrero).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->text('notes')->nullable();
            $table->dateTime('due_at')->nullable()->index();
            $table->boolean('all_day')->default(false);
            $table->string('repeat', 12)->nullable();
            $table->dateTime('repeat_from')->nullable();
            $table->boolean('important')->default(false);
            $table->string('timezone', 40)->nullable();
            $table->timestamp('done_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['due_at']);
            $table->dropColumn(['notes', 'due_at', 'all_day', 'repeat', 'repeat_from', 'important', 'timezone', 'done_at']);
        });
    }
};
