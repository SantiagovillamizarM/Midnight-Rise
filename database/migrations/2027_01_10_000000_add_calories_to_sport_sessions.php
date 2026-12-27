<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calorías de cada sesión: estimadas con el peso de ese día (MET × kg × horas)
 * o las que la persona escribió (por ejemplo, las de su reloj).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sport_sessions', function (Blueprint $table) {
            $table->unsignedInteger('calories')->nullable()->after('distance_m');
            $table->boolean('calories_manual')->default(false)->after('calories');
        });
    }

    public function down(): void
    {
        Schema::table('sport_sessions', function (Blueprint $table) {
            $table->dropColumn(['calories', 'calories_manual']);
        });
    }
};
