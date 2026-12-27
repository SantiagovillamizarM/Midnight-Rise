<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dinero: cuentas, categorías (con presupuesto), movimientos, pagos fijos,
 * metas de ahorro y deudas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('kind', 10); // efectivo | banco | digital | tarjeta | ahorro
            $table->string('color', 9)->default('#9aa6ff');
            $table->decimal('initial_balance', 15, 2)->default(0);
            $table->boolean('archived')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('money_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 30);
            $table->string('kind', 8); // gasto | ingreso
            $table->string('icon', 20);
            $table->string('color', 9);
            $table->decimal('budget', 15, 2)->nullable(); // tope mensual (solo gastos)
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->decimal('target', 15, 2);
            $table->date('deadline')->nullable();
            $table->string('color', 9)->default('#7fe0a8');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8); // debo | meDeben
            $table->string('person', 60);
            $table->decimal('amount', 15, 2);
            $table->date('due_date')->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('recurring_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('type', 8); // gasto | ingreso
            $table->decimal('amount', 15, 2);
            $table->foreignId('account_id')->nullable()->constrained('money_accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('money_categories')->nullOnDelete();
            $table->string('frequency', 8); // mensual | anual
            $table->date('next_date');
            $table->unsignedTinyInteger('remind_days')->nullable(); // null = sin aviso
            $table->boolean('auto')->default(false); // se anota solo el día que toca
            $table->string('timezone', 64)->nullable();
            $table->date('notified_for')->nullable();
            $table->timestamps();
        });

        // Movimientos. sign = efecto en account_id (+1 entra, −1 sale); las transferencias además suman en to_account_id.
        Schema::create('money_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 13); // gasto | ingreso | transferencia | ahorro | prestamo | abono
            $table->decimal('amount', 15, 2);
            $table->smallInteger('sign');
            $table->foreignId('account_id')->constrained('money_accounts')->cascadeOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('money_accounts')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('money_categories')->nullOnDelete();
            $table->foreignId('goal_id')->nullable()->constrained('savings_goals')->cascadeOnDelete();
            $table->foreignId('debt_id')->nullable()->constrained('debts')->cascadeOnDelete();
            $table->foreignId('recurring_id')->nullable()->constrained('recurring_payments')->nullOnDelete();
            $table->date('date');
            $table->string('note', 120)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('money_currency', 3)->default('COP');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('money_currency'));
        Schema::dropIfExists('money_transactions');
        Schema::dropIfExists('recurring_payments');
        Schema::dropIfExists('debts');
        Schema::dropIfExists('savings_goals');
        Schema::dropIfExists('money_categories');
        Schema::dropIfExists('money_accounts');
    }
};
