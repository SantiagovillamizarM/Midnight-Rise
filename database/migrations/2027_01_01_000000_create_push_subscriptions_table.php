<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificaciones: cada navegador o celular donde el usuario las activó (una suscripción
 * por dispositivo). En los recordatorios, notified_for guarda para qué fecha ya se avisó:
 * así no se avisa dos veces lo mismo, y al moverse la fecha (repetir, posponer) se vuelve a avisar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint', 500)->unique();
            $table->string('p256dh', 120);
            $table->string('auth', 60);
            $table->string('agent', 120)->nullable();
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dateTime('notified_for')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('notified_for');
        });
        Schema::dropIfExists('push_subscriptions');
    }
};
