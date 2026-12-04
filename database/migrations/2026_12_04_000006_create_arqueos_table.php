<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arqueos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caja_id')->constrained('cajas');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->dateTime('fecha');
            $table->decimal('ventas_efectivo', 14, 2);
            $table->decimal('efectivo_esperado', 14, 2);
            $table->decimal('efectivo_contado', 14, 2);
            // Contado menos esperado: negativo = faltante, positivo = sobrante
            $table->decimal('diferencia', 14, 2);
            $table->timestamps();

            $table->index(['caja_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('arqueos');
    }
};
