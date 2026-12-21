<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Para que el gym funcione sin internet: el celular crea el entreno y sus series con un
 * identificador propio (uuid / uid) y los sube cuando hay señal. Con eso, reenviar lo mismo
 * varias veces no duplica nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workouts', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id');
        });
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->string('uid', 40)->nullable()->after('workout_id');
        });

        // Los que ya existen reciben su identificador
        DB::table('workouts')->whereNull('uuid')->orderBy('id')->each(
            fn ($w) => DB::table('workouts')->where('id', $w->id)->update(['uuid' => (string) Str::uuid()])
        );
        DB::table('workout_sets')->whereNull('uid')->orderBy('id')->each(
            fn ($s) => DB::table('workout_sets')->where('id', $s->id)->update(['uid' => (string) Str::uuid()])
        );

        Schema::table('workouts', function (Blueprint $table) {
            $table->unique('uuid');
        });
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->unique(['workout_id', 'uid']);
        });
    }

    public function down(): void
    {
        Schema::table('workout_sets', function (Blueprint $table) {
            $table->dropUnique(['workout_id', 'uid']);
            $table->dropColumn('uid');
        });
        Schema::table('workouts', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
