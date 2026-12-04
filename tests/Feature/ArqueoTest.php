<?php

namespace Tests\Feature;

use App\Models\Arqueo;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArqueoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private bool $apiCaido = false;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(fn () => $this->apiCaido
            ? Http::response(['message' => 'Server Error'], 500)
            : Http::response($this->respuestaAceptada()));
    }

    private function cajero(): Usuario
    {
        return Usuario::where('email', 'cajero@pos.test')->firstOrFail();
    }

    private function admin(): Usuario
    {
        return Usuario::where('email', 'admin@pos.test')->firstOrFail();
    }

    private function abrirCaja(Usuario $usuario, string $base = '100000'): Caja
    {
        return Caja::create([
            'usuario_id' => $usuario->id,
            'base_inicial' => $base,
            'abierta_en' => now(),
        ]);
    }

    // 2 Café americano + 1 Hamburguesa = $ 39.270
    private function vender(Usuario $usuario, int $codigoDian = MedioPago::EFECTIVO): void
    {
        $this->actingAs($usuario)->postJson('/ventas', [
            'cliente_id' => Cliente::where('numero_identificacion', '222222222222')->value('id'),
            'medio_pago_id' => MedioPago::where('codigo_dian', $codigoDian)->value('id'),
            'recibido' => $codigoDian === MedioPago::EFECTIVO ? 50000 : 39270,
            'items' => [
                ['producto_id' => Producto::where('codigo', 'BEB-001')->value('id'), 'cantidad' => 2],
                ['producto_id' => Producto::where('codigo', 'PLA-002')->value('id'), 'cantidad' => 1],
            ],
        ])->assertCreated();
    }

    private function respuestaAceptada(): array
    {
        return [
            'success' => true,
            'message' => 'Documento procesado',
            'ResponseDian' => ['Envelope' => ['Body' => ['SendBillSyncResponse' => ['SendBillSyncResult' => [
                'IsValid' => 'true',
                'StatusCode' => '00',
                'StatusDescription' => 'Procesado Correctamente.',
                'ErrorMessage' => ['string' => []],
            ]]]]],
            'cufe' => 'cufe-de-prueba',
        ];
    }

    private function cajaConVentas(): Caja
    {
        $caja = $this->abrirCaja($this->cajero());
        $this->vender($this->cajero());
        $this->vender($this->cajero(), 49);

        return $caja;
    }

    private function arquear(Caja $caja, mixed $contado, ?Usuario $usuario = null)
    {
        return $this->actingAs($usuario ?? $this->cajero())
            ->from("/caja/{$caja->id}/arqueos")
            ->post("/caja/{$caja->id}/arqueos", ['efectivo_contado' => $contado]);
    }

    public function test_arqueo_con_faltante_guarda_quien_cuando_y_los_valores(): void
    {
        $this->freezeTime();
        $caja = $this->cajaConVentas();

        $this->arquear($caja, 137270)
            ->assertRedirect("/caja/{$caja->id}/arqueos")
            ->assertSessionHasNoErrors();

        $arqueo = Arqueo::sole();
        $this->assertEquals($caja->id, $arqueo->caja_id);
        $this->assertEquals($this->cajero()->id, $arqueo->usuario_id);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $arqueo->fecha->format('Y-m-d H:i:s'));
        $this->assertSame('39270.00', $arqueo->ventas_efectivo);
        $this->assertSame('139270.00', $arqueo->efectivo_esperado);
        $this->assertSame('137270.00', $arqueo->efectivo_contado);
        $this->assertSame('-2000.00', $arqueo->diferencia);
        $this->assertSame(Arqueo::FALTANTE, $arqueo->resultado());
        $this->assertSame('Arqueo guardado: faltante de $ 2.000.', session('estado'));
    }

    public function test_arqueo_con_sobrante(): void
    {
        $caja = $this->cajaConVentas();

        $this->arquear($caja, 140000)->assertSessionHasNoErrors();

        $arqueo = Arqueo::sole();
        $this->assertSame('730.00', $arqueo->diferencia);
        $this->assertSame(Arqueo::SOBRANTE, $arqueo->resultado());
        $this->assertSame('Arqueo guardado: sobrante de $ 730.', session('estado'));
    }

    public function test_arqueo_cuadrado(): void
    {
        $caja = $this->cajaConVentas();

        $this->arquear($caja, 139270)->assertSessionHasNoErrors();

        $arqueo = Arqueo::sole();
        $this->assertSame('0.00', $arqueo->diferencia);
        $this->assertSame(Arqueo::CUADRADO, $arqueo->resultado());
        $this->assertSame('Arqueo guardado: caja cuadrada.', session('estado'));
    }

    public function test_cuenta_las_ventas_en_efectivo_con_error_del_api(): void
    {
        $this->apiCaido = true;
        $caja = $this->abrirCaja($this->cajero());
        $this->vender($this->cajero());
        $this->assertSame('error', Venta::sole()->estado);

        $this->arquear($caja, 139270)->assertSessionHasNoErrors();

        $this->assertSame('139270.00', Arqueo::sole()->efectivo_esperado);
    }

    public function test_las_ventas_de_otra_caja_no_cuentan(): void
    {
        $caja = $this->cajaConVentas();
        $this->abrirCaja($this->admin(), '20000');
        $this->vender($this->admin());

        $this->arquear($caja, 139270)->assertSessionHasNoErrors();

        $arqueo = Arqueo::sole();
        $this->assertSame('39270.00', $arqueo->ventas_efectivo);
        $this->assertSame('139270.00', $arqueo->efectivo_esperado);
    }

    public function test_el_arqueo_es_ciego_hasta_guardar(): void
    {
        $caja = $this->cajaConVentas();

        $this->actingAs($this->cajero())
            ->get("/caja/{$caja->id}/arqueos")
            ->assertOk()
            ->assertSee('Arqueo de caja')
            ->assertSee('Efectivo contado')
            ->assertSee('Todavía no hay arqueos de esta caja.')
            ->assertDontSee('$ 139.270')
            ->assertDontSee('$ 39.270');

        $this->arquear($caja, 137270);

        $this->actingAs($this->cajero())
            ->get("/caja/{$caja->id}/arqueos")
            ->assertOk()
            ->assertSee('$ 139.270')
            ->assertSee('$ 137.270')
            ->assertSee('Faltante')
            ->assertSee($this->cajero()->nombre);
    }

    public function test_permisos_del_cajero_y_del_admin(): void
    {
        $delCajero = $this->abrirCaja($this->cajero());
        $delAdmin = $this->abrirCaja($this->admin());

        $this->actingAs($this->cajero())->get("/caja/{$delAdmin->id}/arqueos")->assertForbidden();
        $this->arquear($delAdmin, 100000)->assertForbidden();
        $this->assertSame(0, Arqueo::count());

        $this->actingAs($this->admin())->get("/caja/{$delCajero->id}/arqueos")->assertOk();
        $this->arquear($delCajero, 100000, $this->admin())->assertSessionHasNoErrors();

        $arqueo = Arqueo::sole();
        $this->assertEquals($delCajero->id, $arqueo->caja_id);
        $this->assertEquals($this->admin()->id, $arqueo->usuario_id);
    }

    public function test_no_se_arquea_una_caja_cerrada(): void
    {
        $caja = $this->abrirCaja($this->cajero());
        $caja->update(['cerrada_en' => now()]);

        $this->arquear($caja, 100000)->assertSessionHasErrors([
            'caja' => "La caja #{$caja->id} está cerrada: no se puede hacer el arqueo.",
        ]);

        $this->assertSame(0, Arqueo::count());
    }

    public function test_el_efectivo_contado_es_obligatorio_y_no_negativo(): void
    {
        $caja = $this->abrirCaja($this->cajero());

        $this->arquear($caja, '')->assertSessionHasErrors(['efectivo_contado' => 'Escriba el efectivo contado.']);
        $this->arquear($caja, -1)->assertSessionHasErrors(['efectivo_contado' => 'El efectivo contado no puede ser negativo.']);

        $this->assertSame(0, Arqueo::count());
    }

    public function test_el_efectivo_contado_no_acepta_puntos_de_miles_ni_mas_de_dos_decimales(): void
    {
        $caja = $this->abrirCaja($this->cajero());
        $mensaje = 'Escriba el efectivo contado sin puntos de miles y con máximo dos decimales.';

        $this->arquear($caja, '50.000')->assertSessionHasErrors(['efectivo_contado' => $mensaje]);
        $this->arquear($caja, '100.005')->assertSessionHasErrors(['efectivo_contado' => $mensaje]);

        $this->assertSame(0, Arqueo::count());
    }

    public function test_base_y_contado_con_centavos(): void
    {
        $caja = $this->abrirCaja($this->cajero(), '100000.50');
        $this->vender($this->cajero());

        $this->arquear($caja, '139270.50')->assertSessionHasNoErrors();

        $arqueo = Arqueo::sole();
        $this->assertSame('139270.50', $arqueo->efectivo_esperado);
        $this->assertSame('0.00', $arqueo->diferencia);
        $this->assertSame(Arqueo::CUADRADO, $arqueo->resultado());
    }

    public function test_dos_arqueos_quedan_en_el_historial(): void
    {
        $caja = $this->abrirCaja($this->cajero());

        $this->arquear($caja, 100000)->assertSessionHasNoErrors();
        $this->arquear($caja, 99000)->assertSessionHasNoErrors();

        $this->assertSame(2, $caja->arqueos()->count());
        $this->actingAs($this->cajero())
            ->get("/caja/{$caja->id}/arqueos")
            ->assertOk()
            ->assertSee('Cuadrado')
            ->assertSee('Faltante');
    }

    public function test_la_pantalla_caja_enlaza_al_arqueo(): void
    {
        $caja = $this->abrirCaja($this->cajero());

        $this->actingAs($this->cajero())
            ->get('/caja')
            ->assertOk()
            ->assertSee('Arqueo de caja')
            ->assertSee(route('caja.arqueos', $caja), false);

        $this->actingAs($this->cajero())
            ->get("/caja/{$caja->id}")
            ->assertOk()
            ->assertSee('Arqueo de caja')
            ->assertSee(route('caja.arqueos', $caja), false);
    }

    public function test_el_efectivo_contado_en_forma_de_arreglo_da_aviso_de_validacion(): void
    {
        $caja = $this->abrirCaja($this->cajero());

        $this->arquear($caja, ['139270'])->assertSessionHasErrors(['efectivo_contado' => 'El efectivo contado debe ser un número.']);

        $this->assertSame(0, Arqueo::count());
    }
}
