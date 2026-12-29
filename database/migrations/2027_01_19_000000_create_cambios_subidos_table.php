<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cambios ya recibidos de la app (App\Http\Middleware\CambioUnico), para no repetirlos si llegan dos veces. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cambios_subidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->unsignedSmallInteger('estado')->default(0);
            $table->longText('respuesta')->nullable();
            $table->timestamp('created_at')->index();
            $table->unique(['user_id', 'uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cambios_subidos');
    }
};
