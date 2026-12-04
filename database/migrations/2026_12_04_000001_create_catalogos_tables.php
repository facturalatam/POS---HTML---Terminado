<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categoria_id')->constrained('categorias');
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 120);
            $table->decimal('precio', 14, 2);
            $table->string('icono', 16)->nullable();
            $table->string('color', 9)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('etiqueta', 120);
            $table->string('nombre', 200);
            $table->string('numero_identificacion', 20)->unique();
            $table->unsignedTinyInteger('dv')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('direccion', 200)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('registro_mercantil', 30)->nullable();
            $table->unsignedInteger('tipo_documento_identificacion_id');
            $table->unsignedInteger('tipo_organizacion_id');
            $table->unsignedInteger('tipo_responsabilidad_id');
            $table->unsignedInteger('municipio_id');
            $table->unsignedInteger('tipo_regimen_id');
            $table->timestamps();
        });

        Schema::create('medios_pago', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('codigo_dian')->unique();
            $table->string('nombre', 60);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medios_pago');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('categorias');
    }
};
