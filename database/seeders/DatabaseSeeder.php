<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->usuarios();
        $this->catalogo();
        $this->clientes();
        $this->mediosPago();

        // No se pisa la configuración existente para no reiniciar el consecutivo
        Configuracion::actual();
    }

    private function usuarios(): void
    {
        Usuario::firstOrCreate(['email' => 'admin@pos.test'], [
            'nombre' => 'Administrador',
            'password' => 'admin123',
            'rol' => Usuario::ROL_ADMIN,
        ]);

        Usuario::firstOrCreate(['email' => 'cajero@pos.test'], [
            'nombre' => 'Cajero de turno',
            'password' => 'cajero123',
            'rol' => Usuario::ROL_CAJERO,
        ]);
    }

    private function catalogo(): void
    {
        $categorias = [];
        foreach (['Bebidas', 'Panadería', 'Platos', 'Postres'] as $orden => $nombre) {
            $categorias[$nombre] = Categoria::updateOrCreate(['nombre' => $nombre], ['orden' => $orden + 1])->id;
        }

        // Precios SIN IVA, en pesos colombianos
        $productos = [
            ['BEB-001', 'Café americano', 4500, 'Bebidas', '☕', '#F6EBDD'],
            ['BEB-002', 'Capuchino', 6800, 'Bebidas', '☕', '#F3E4D3'],
            ['BEB-003', 'Jugo de lulo', 7500, 'Bebidas', '🥤', '#EEF6DF'],
            ['BEB-004', 'Agua sin gas', 3200, 'Bebidas', '💧', '#E3EFFA'],
            ['PAN-001', 'Pandebono', 2800, 'Panadería', '🥯', '#FBF1D9'],
            ['PAN-002', 'Croissant', 5200, 'Panadería', '🥐', '#FBEBD3'],
            ['PAN-003', 'Empanada', 3500, 'Panadería', '🥟', '#F9E6CC'],
            ['PLA-001', 'Arepa con queso', 9800, 'Platos', '🫓', '#FCF3D8'],
            ['PLA-002', 'Hamburguesa', 24000, 'Platos', '🍔', '#F8E5D6'],
            ['PLA-003', 'Ensalada César', 21500, 'Platos', '🥗', '#E7F3E1'],
            ['PLA-004', 'Pizza personal', 19900, 'Platos', '🍕', '#FBE3DA'],
            ['POS-001', 'Torta de chocolate', 8900, 'Postres', '🍰', '#F5E1E6'],
            ['POS-002', 'Helado', 6500, 'Postres', '🍨', '#EAE6F7'],
        ];

        foreach ($productos as [$codigo, $nombre, $precio, $categoria, $icono, $color]) {
            Producto::updateOrCreate(['codigo' => $codigo], [
                'categoria_id' => $categorias[$categoria],
                'nombre' => $nombre,
                'precio' => $precio,
                'icono' => $icono,
                'color' => $color,
                'activo' => true,
            ]);
        }
    }

    private function clientes(): void
    {
        Cliente::updateOrCreate(['numero_identificacion' => '222222222222'], [
            'etiqueta' => 'Consumidor final',
            'nombre' => 'CONSUMIDOR FINAL',
            'dv' => null,
            'telefono' => '0000000',
            'direccion' => 'NO REGISTRA',
            'email' => 'consumidor@final.com',
            'registro_mercantil' => '0000000-00',
            'tipo_documento_identificacion_id' => 3,
            'tipo_organizacion_id' => 2,
            'tipo_responsabilidad_id' => 117,
            'municipio_id' => 820,
            'tipo_regimen_id' => 2,
        ]);

        Cliente::updateOrCreate(['numero_identificacion' => '900123456'], [
            'etiqueta' => 'Cliente Demo SAS (NIT)',
            'nombre' => 'CLIENTE DEMO SAS',
            'dv' => 8,
            'telefono' => '3001234567',
            'direccion' => 'CALLE 10 # 20-30',
            'email' => 'compras@clientedemo.co',
            'registro_mercantil' => '0000000-00',
            'tipo_documento_identificacion_id' => 6,
            'tipo_organizacion_id' => 1,
            'tipo_responsabilidad_id' => 117,
            'municipio_id' => 820,
            'tipo_regimen_id' => 1,
        ]);
    }

    private function mediosPago(): void
    {
        $medios = [
            [MedioPago::EFECTIVO, 'Efectivo'],
            [49, 'Tarjeta débito'],
            [48, 'Tarjeta crédito'],
            [47, 'Transferencia'],
        ];

        foreach ($medios as $orden => [$codigo, $nombre]) {
            MedioPago::updateOrCreate(['codigo_dian' => $codigo], [
                'nombre' => $nombre,
                'orden' => $orden + 1,
                'activo' => true,
            ]);
        }
    }
}
