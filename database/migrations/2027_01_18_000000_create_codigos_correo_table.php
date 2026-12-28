<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Códigos de 6 dígitos que se mandan al correo (recuperar contraseña y confirmar correo). Uno por tipo y cuenta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('codigos_correo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->string('correo'); // a cuál se mandó: si lo cambia, el código deja de servir
            $table->string('codigo'); // cifrado, como las contraseñas
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->timestamp('vence_at');
            $table->unique(['user_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_correo');
    }
};
