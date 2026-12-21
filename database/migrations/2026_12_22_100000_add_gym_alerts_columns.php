<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alertas de malos hábitos del gym (resources/data/gym-malos-habitos.json):
 * - workout_sets.done_at: cuándo se marcó la serie (para medir el descanso).
 * - workouts.alerts: alertas ya mostradas en ese entreno (no se repiten).
 * - users.muted_alerts: alertas que el usuario pidió no volver a ver.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->timestamp('done_at')->nullable()->after('done');
        });
        Schema::table('workouts', function (Blueprint $table) {
            $table->json('alerts')->nullable()->after('finished_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->json('muted_alerts')->nullable()->after('avatar');
        });
    }

    public function down(): void
    {
        Schema::table('workout_sets', fn (Blueprint $table) => $table->dropColumn('done_at'));
        Schema::table('workouts', fn (Blueprint $table) => $table->dropColumn('alerts'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('muted_alerts'));
    }
};
