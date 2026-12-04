<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('nit_emisor', 20)->nullable();
            $table->string('prefijo', 10);
            $table->string('resolucion', 30);
            $table->unsignedBigInteger('siguiente_numero');
            $table->string('test_set_id', 100)->nullable();
            $table->boolean('enviar_correo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones');
    }
};
