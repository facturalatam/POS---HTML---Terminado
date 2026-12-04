<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\ReporteVentasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReporteTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private int $numero = 1;

    private function admin(): Usuario
    {
        return Usuario::where('email', 'admin@pos.test')->firstOrFail();
    }

    private function cajero(): Usuario
    {
        return Usuario::where('email', 'cajero@pos.test')->firstOrFail();
    }

    // $lineas: código del producto => cantidad
    private function venta(string $fecha, int $codigoDian, string $estado, array $lineas): Venta
    {
        $detalles = [];
        $subtotal = 0;
        $iva = 0;

        foreach ($lineas as $codigo => $cantidad) {
            $producto = Producto::where('codigo', $codigo)->firstOrFail();
            $precio = (int) round(((float) $producto->precio) * 100);
            $base = $precio * $cantidad;
            $ivaLinea = (int) round($base * 19 / 100);
            $subtotal += $base;
            $iva += $ivaLinea;

            $detalles[] = [
                'producto_id' => $producto->id,
                'codigo' => $producto->codigo,
                'descripcion' => $producto->nombre,
                'cantidad' => $cantidad,
                'precio' => $precio / 100,
                'porcentaje_iva' => 19,
                'base' => $base / 100,
                'iva' => $ivaLinea / 100,
                'total' => ($base + $ivaLinea) / 100,
            ];
        }

        $total = ($subtotal + $iva) / 100;

        $venta = Venta::create([
            'usuario_id' => $this->cajero()->id,
            'cliente_id' => Cliente::where('numero_identificacion', '222222222222')->value('id'),
            'medio_pago_id' => MedioPago::where('codigo_dian', $codigoDian)->value('id'),
            'prefijo' => 'SETP',
            'numero' => $this->numero++,
            'resolucion' => '18760000001',
            'fecha' => Carbon::parse($fecha),
            'subtotal' => $subtotal / 100,
            'iva' => $iva / 100,
            'total' => $total,
            'recibido' => $total,
            'cambio' => 0,
            'estado' => $estado,
        ]);
        $venta->detalles()->createMany($detalles);

        return $venta;
    }

    // Diciembre: 39.270 + 5.355 + 9.996 = 54.621; noviembre: 28.560
    private function ventas(): void
    {
        $this->venta('2026-12-02 10:00:00', MedioPago::EFECTIVO, Venta::ACEPTADA, ['BEB-001' => 2, 'PLA-002' => 1]);
        $this->venta('2026-12-02 18:30:00', 49, Venta::PENDIENTE, ['BEB-001' => 1]);
        $this->venta('2026-12-03 09:00:00', 47, Venta::ERROR, ['PAN-001' => 3]);
        $this->venta('2026-11-30 20:00:00', MedioPago::EFECTIVO, Venta::ACEPTADA, ['PLA-002' => 1]);
    }

    public function test_por_defecto_muestra_el_mes_actual(): void
    {
        $this->ventas();
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00'));

        $this->actingAs($this->admin())
            ->get('/reportes')
            ->assertOk()
            ->assertSee('value="2026-12-01"', false)
            ->assertSee('value="2026-12-31"', false)
            ->assertSee('02/12/2026')
            ->assertSee('Café americano')
            ->assertSee('Tarjeta débito')
            ->assertSee('$ 54.621')
            ->assertDontSee('$ 83.181')
            ->assertDontSee('Quitar filtro');
    }

    public function test_los_tres_reportes_dan_el_mismo_total_con_todas_las_ventas(): void
    {
        $this->ventas();
        $reportes = app(ReporteVentasService::class);
        $desde = Carbon::parse('2026-12-01');
        $hasta = Carbon::parse('2026-12-31');

        $porDia = $reportes->porDia($desde, $hasta);
        $porProducto = $reportes->porProducto($desde, $hasta);
        $porMedioPago = $reportes->porMedioPago($desde, $hasta);

        $this->assertSame('54621.00', $porDia['totales']['total']);
        $this->assertSame('54621.00', $porProducto['totales']['total']);
        $this->assertSame('54621.00', $porMedioPago['totales']['total']);
        $this->assertSame('45900.00', $porDia['totales']['subtotal']);
        $this->assertSame('8721.00', $porDia['totales']['iva']);
        $this->assertSame(3, $porDia['totales']['ventas']);
        $this->assertSame(7, $porProducto['totales']['cantidad']);

        $this->assertCount(2, $porDia['filas']);
        $this->assertSame('02/12/2026', $porDia['filas'][0]->dia->format('d/m/Y'));
        $this->assertSame(2, $porDia['filas'][0]->ventas);
        $this->assertSame('44625.00', $porDia['filas'][0]->total);
        $this->assertSame('9996.00', $porDia['filas'][1]->total);

        $cafe = $porProducto['filas']->firstWhere('codigo', 'BEB-001');
        $this->assertSame(3, $cafe->cantidad);
        $this->assertSame('13500.00', $cafe->subtotal);
        $this->assertSame('2565.00', $cafe->iva);
        $this->assertSame('16065.00', $cafe->total);

        $this->assertSame(['Efectivo', 'Tarjeta débito', 'Transferencia'], $porMedioPago['filas']->pluck('medio_pago')->all());
        $this->assertSame('39270.00', $porMedioPago['filas'][0]->total);
    }

    public function test_filtra_por_rango_de_fechas(): void
    {
        $this->ventas();

        $this->actingAs($this->admin())
            ->get('/reportes?desde=2026-11-01&hasta=2026-11-30')
            ->assertOk()
            ->assertSee('$ 28.560')
            ->assertDontSee('$ 54.621')
            ->assertSee('Quitar filtro');

        $this->actingAs($this->admin())
            ->get('/reportes?desde=2026-10-01&hasta=2026-10-31')
            ->assertOk()
            ->assertSee('No hay ventas en ese rango de fechas.')
            ->assertDontSee('Exportar Excel');
    }

    public function test_descarga_el_reporte_en_csv(): void
    {
        $this->ventas();

        $respuesta = $this->actingAs($this->admin())
            ->get('/reportes/producto/csv?desde=2026-12-01&hasta=2026-12-31')
            ->assertOk()
            ->assertDownload('ventas-por-producto-2026-12-01-al-2026-12-31.csv');

        $this->assertStringContainsString('text/csv', $respuesta->headers->get('Content-Type'));

        $csv = $respuesta->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Facturalatam POS', $csv);
        $this->assertStringContainsString('Desde;01/12/2026;Hasta;31/12/2026', $csv);
        $this->assertStringContainsString('BEB-001;"Café americano";3;13500,00;2565,00;16065,00', $csv);
        $this->assertStringContainsString('TOTAL;;7;45900,00;8721,00;54621,00', $csv);

        $csv = $this->actingAs($this->admin())
            ->get('/reportes/medio-pago/csv?desde=2026-12-01&hasta=2026-12-31')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Efectivo;1;33000,00;6270,00;39270,00', $csv);
        $this->assertStringContainsString('TOTAL;3;45900,00;8721,00;54621,00', $csv);
    }

    public function test_solo_el_admin_ve_los_reportes(): void
    {
        $this->actingAs($this->cajero())->get('/reportes')->assertForbidden();
        $this->actingAs($this->cajero())->get('/reportes/dia/csv')->assertForbidden();
        $this->actingAs($this->cajero())->get('/ventas')->assertOk()->assertDontSee('/reportes"', false);

        $this->actingAs($this->admin())->get('/ventas')->assertOk()->assertSee('/reportes"', false);
    }

    public function test_rango_invalido_vuelve_con_el_error(): void
    {
        $this->actingAs($this->admin())
            ->get('/reportes?desde=2026-12-10&hasta=2026-12-01')
            ->assertRedirect(route('reportes.index'))
            ->assertSessionHasErrors('hasta');

        $this->actingAs($this->admin())
            ->get('/reportes?desde=2026-12-01')
            ->assertRedirect(route('reportes.index'))
            ->assertSessionHasErrors('hasta');
    }

    public function test_fecha_en_arreglo_vuelve_con_el_error(): void
    {
        $this->actingAs($this->admin())
            ->get('/reportes?desde[]=x&hasta=2026-12-01')
            ->assertRedirect(route('reportes.index'))
            ->assertSessionHasErrors(['desde' => 'La fecha inicial no es válida.']);

        $this->actingAs($this->admin())
            ->get('/reportes/dia/csv?desde=2026-12-01&hasta[]=x')
            ->assertRedirect(route('reportes.index'))
            ->assertSessionHasErrors(['hasta' => 'La fecha final no es válida.']);
    }

    public function test_reporte_desconocido_no_existe(): void
    {
        $this->actingAs($this->admin())->get('/reportes/otro/csv')->assertNotFound();
    }
}
