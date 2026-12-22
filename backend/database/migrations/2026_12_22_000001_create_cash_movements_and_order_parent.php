<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mejoras de caja (parte 3):
 *
 * - cash_movements: gastos y retiros de efectivo de una caja (importe + motivo). Se
 *   descuentan del efectivo esperado; NO tocan ventas ni totales por medio de pago.
 * - orders.parent_order_id: un artículo agregado después a una venta ya cobrada se
 *   guarda como un pedido kind="agregado" colgado de la venta original (su propio
 *   medio de pago suma a la caja; no cuenta como una venta más).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 10); // gasto | retiro
            $table->unsignedInteger('amount'); // pesos enteros
            $table->string('reason', 200);
            $table->timestamps();

            $table->index(['cash_register_id', 'created_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('parent_order_id')->nullable()->after('kind')->constrained('orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_order_id');
        });

        Schema::dropIfExists('cash_movements');
    }
};
