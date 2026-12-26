<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos de recordatorios con racha propia: cada grupo puede llevar su racha (días seguidos
 * completando algo de ese grupo). Cada vez que se completa se guarda en qué grupo estaba, así la
 * racha no cambia si después el recordatorio se mueve de grupo o se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_lists', function (Blueprint $table) {
            $table->boolean('streak')->default(false);
        });

        Schema::table('task_completions', function (Blueprint $table) {
            $table->foreignId('task_list_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['task_list_id', 'completed_at']);
        });

        // Lo ya completado cuenta en el grupo en el que está hoy ese recordatorio
        DB::table('task_completions')->whereNotNull('task_id')->update([
            'task_list_id' => DB::table('tasks')->select('task_list_id')->whereColumn('tasks.id', 'task_completions.task_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('task_completions', function (Blueprint $table) {
            $table->dropIndex(['task_list_id', 'completed_at']);
            $table->dropConstrainedForeignId('task_list_id');
        });
        Schema::table('task_lists', function (Blueprint $table) {
            $table->dropColumn('streak');
        });
    }
};
