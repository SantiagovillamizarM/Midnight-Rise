<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos de rutinas. users.routine_group_id es el activo (por eso solo puede haber uno). Las rutinas que ya
 * existen quedan en un grupo "Mi gym", activo. Las columnas van sin llave foránea: en SQLite agregarla
 * obliga a rehacer la tabla y se perderían los ejercicios de las rutinas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routine_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->timestamps();
        });
        Schema::table('routines', fn (Blueprint $table) => $table->unsignedBigInteger('routine_group_id')->nullable()->index());
        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('routine_group_id')->nullable());

        foreach (DB::table('routines')->distinct()->pluck('user_id') as $user) {
            $id = DB::table('routine_groups')->insertGetId(['user_id' => $user, 'name' => 'Mi gym', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('routines')->where('user_id', $user)->update(['routine_group_id' => $id]);
            DB::table('users')->where('id', $user)->update(['routine_group_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('routines', fn (Blueprint $table) => $table->dropIndex(['routine_group_id']));
        Schema::table('routines', fn (Blueprint $table) => $table->dropColumn('routine_group_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('routine_group_id'));
        Schema::dropIfExists('routine_groups');
    }
};
