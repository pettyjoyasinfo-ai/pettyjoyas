<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Juego navideño de la tienda (Papá Noel tira regalos a la chimenea).
 *
 * - coupons.source: de dónde salió el cupón. Los que genera el juego llevan
 *   "juego_navidad" y no se mezclan con los cupones cargados a mano.
 * - navidad_game_plays: una fila por dispositivo y campaña (ej. "navidad-2026"),
 *   con los intentos usados y el cupón ganado. El dispositivo es un id al azar
 *   que guarda el navegador (el juego es libre, sin email ni cuenta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('source', 30)->nullable()->after('description');
            $table->index('source');
        });

        Schema::create('navidad_game_plays', function (Blueprint $table) {
            $table->id();
            $table->string('campaign', 30);
            $table->string('device_id', 64);
            $table->string('ip', 45)->nullable();
            $table->unsignedTinyInteger('attempts_used')->default(0);
            $table->boolean('won')->default(false);
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->timestamps();

            $table->unique(['campaign', 'device_id']);
            $table->index(['campaign', 'ip', 'won']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('navidad_game_plays');

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
    }
};
