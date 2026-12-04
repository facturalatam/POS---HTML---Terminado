<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->decimal('base_inicial', 14, 2);
            $table->dateTime('abierta_en');
            $table->dateTime('cerrada_en')->nullable();
            // Solo tiene valor mientras la caja está abierta: una caja abierta por usuario
            $table->unsignedBigInteger('abierta_usuario_id')->nullable()->storedAs('if(cerrada_en is null, usuario_id, null)')->unique();
            $table->timestamps();

            $table->index(['usuario_id', 'abierta_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cajas');
    }
};
