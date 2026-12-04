<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->foreignId('cliente_id')->constrained('clientes');
            $table->foreignId('medio_pago_id')->constrained('medios_pago');
            $table->string('prefijo', 10);
            $table->unsignedBigInteger('numero');
            $table->string('resolucion', 30);
            $table->dateTime('fecha');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('iva', 14, 2);
            $table->decimal('total', 14, 2);
            $table->decimal('recibido', 14, 2);
            $table->decimal('cambio', 14, 2)->default(0);
            $table->string('estado', 20)->default('pendiente');
            $table->string('cufe', 120)->nullable();
            $table->string('zip_key', 100)->nullable();
            $table->text('qr')->nullable();
            $table->string('url_pdf', 500)->nullable();
            $table->string('url_xml', 500)->nullable();
            $table->text('mensaje')->nullable();
            $table->json('solicitud')->nullable();
            $table->json('respuesta')->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->timestamp('enviada_en')->nullable();
            $table->timestamps();

            $table->unique(['prefijo', 'numero']);
            $table->index(['estado', 'fecha']);
        });

        Schema::create('venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
            $table->string('codigo', 30);
            $table->string('descripcion', 200);
            $table->unsignedInteger('cantidad');
            $table->decimal('precio', 14, 2);
            $table->decimal('porcentaje_iva', 5, 2);
            $table->decimal('base', 14, 2);
            $table->decimal('iva', 14, 2);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venta_detalles');
        Schema::dropIfExists('ventas');
    }
};
