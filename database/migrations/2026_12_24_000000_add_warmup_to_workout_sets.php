<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Series de calentamiento: no cuentan en volumen, récords, sugerencias ni en la mayoría de alertas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->boolean('warmup')->default(false)->after('done');
        });
    }

    public function down(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->dropColumn('warmup');
        });
    }
};
