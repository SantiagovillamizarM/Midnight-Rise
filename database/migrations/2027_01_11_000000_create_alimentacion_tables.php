<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alimentación: lo que se come (con calorías y macros), alimentos propios, comidas
 * guardadas, favoritos, vasos de agua y la meta de cada persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Alimentos propios. Los valores son por "base" (100 g, 100 ml o 1 unidad).
        Schema::create('foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('unit', 3); // g | ml | u
            $table->float('base_qty');
            $table->float('kcal');
            $table->float('protein')->default(0);
            $table->float('carbs')->default(0);
            $table->float('fat')->default(0);
            $table->string('portion_name', 40)->nullable();
            $table->float('portion_qty')->nullable();
            $table->timestamps();
        });

        // Lo que se comió: copia los números del alimento, así editar o borrar un alimento no cambia el historial.
        Schema::create('food_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('meal', 10); // desayuno | almuerzo | cena | snack
            $table->string('food', 30)->nullable(); // clave del catálogo o "u{id}" (null = registro rápido)
            $table->string('name', 80);
            $table->float('qty')->nullable();
            $table->string('unit', 3)->nullable();
            $table->float('kcal');
            $table->float('protein')->default(0);
            $table->float('carbs')->default(0);
            $table->float('fat')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::create('saved_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->json('items');
            $table->timestamps();
        });

        Schema::create('food_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('food', 30);
            $table->timestamps();
            $table->unique(['user_id', 'food']);
        });

        Schema::create('water_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedSmallInteger('glasses')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('nut_goal', 10)->nullable();      // bajar | mantener | subir
            $table->string('nut_activity', 10)->nullable();  // sentado | ligero | activo
            $table->unsignedSmallInteger('nut_kcal')->nullable(); // metas escritas a mano (null = automática)
            $table->unsignedSmallInteger('nut_protein')->nullable();
            $table->unsignedSmallInteger('nut_carbs')->nullable();
            $table->unsignedSmallInteger('nut_fat')->nullable();
            $table->unsignedTinyInteger('nut_water')->nullable();
            $table->unsignedSmallInteger('nut_glass_ml')->default(250);
            $table->boolean('nut_exercise')->default(true); // sumar lo quemado a la meta del día
            $table->string('nut_timezone', 64)->nullable();
            $table->timestamp('nut_setup_at')->nullable();
            $table->boolean('aviso_agua')->default(false);
            $table->unsignedTinyInteger('aviso_agua_horas')->default(2);
            $table->unsignedTinyInteger('aviso_agua_desde')->default(8);
            $table->unsignedTinyInteger('aviso_agua_hasta')->default(21);
            $table->timestamp('aviso_agua_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['nut_goal', 'nut_activity', 'nut_kcal', 'nut_protein', 'nut_carbs', 'nut_fat', 'nut_water', 'nut_glass_ml',
                'nut_exercise', 'nut_timezone', 'nut_setup_at', 'aviso_agua', 'aviso_agua_horas', 'aviso_agua_desde', 'aviso_agua_hasta', 'aviso_agua_at']);
        });
        Schema::dropIfExists('water_days');
        Schema::dropIfExists('food_favorites');
        Schema::dropIfExists('saved_meals');
        Schema::dropIfExists('food_entries');
        Schema::dropIfExists('foods');
    }
};
