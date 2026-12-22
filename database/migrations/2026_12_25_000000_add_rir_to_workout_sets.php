<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RIR (reps en reserva): cuántas repeticiones más podía hacer. 0 = fallo, 5 = 5 o más. Opcional. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->unsignedTinyInteger('rir')->nullable()->after('reps');
        });
    }

    public function down(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->dropColumn('rir');
        });
    }
};
