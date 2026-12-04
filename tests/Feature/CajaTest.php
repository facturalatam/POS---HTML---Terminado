<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CajaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function cajero(): Usuario
    {
        return Usuario::where('email', 'cajero@pos.test')->firstOrFail();
    }

    private function admin(): Usuario
    {
        return Usuario::where('email', 'admin@pos.test')->firstOrFail();
    }

    public function test_el_cajero_abre_la_caja_con_la_base_inicial(): void
    {
        $this->freezeTime();

        $this->actingAs($this->cajero())
            ->post('/caja', ['base_inicial' => 100000])
            ->assertRedirect('/pos')
            ->assertSessionHasNoErrors();

        $caja = Caja::sole();
        $this->assertEquals($this->cajero()->id, $caja->usuario_id);
        $this->assertSame('100000.00', $caja->base_inicial);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $caja->abierta_en->format('Y-m-d H:i:s'));
        $this->assertNull($caja->cerrada_en);
        $this->assertSame("Caja #{$caja->id} abierta con base $ 100.000.", session('estado'));
    }

    public function test_un_cajero_no_abre_dos_cajas(): void
    {
        $this->actingAs($this->cajero())->post('/caja', ['base_inicial' => 50000]);

        $this->actingAs($this->cajero())
            ->from('/caja')
            ->post('/caja', ['base_inicial' => 80000])
            ->assertRedirect('/caja')
            ->assertSessionHasErrors('caja');

        $this->assertSame(1, Caja::count());
    }

    public function test_la_base_inicial_es_obligatoria_y_no_negativa(): void
    {
        $this->actingAs($this->cajero())
            ->from('/caja')
            ->post('/caja', ['base_inicial' => ''])
            ->assertSessionHasErrors('base_inicial');

        $this->actingAs($this->cajero())
            ->from('/caja')
            ->post('/caja', ['base_inicial' => -1])
            ->assertSessionHasErrors('base_inicial');

        $this->assertSame(0, Caja::count());
    }

    public function test_dos_usuarios_tienen_caja_abierta_a_la_vez(): void
    {
        $this->actingAs($this->cajero())->post('/caja', ['base_inicial' => 50000])->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->post('/caja', ['base_inicial' => 20000])->assertSessionHasNoErrors();

        $this->assertSame(2, Caja::whereNull('cerrada_en')->count());
    }

    public function test_listado_de_cajas_segun_el_rol(): void
    {
        $this->actingAs($this->cajero())->post('/caja', ['base_inicial' => 50000]);
        $this->actingAs($this->admin())->post('/caja', ['base_inicial' => 20000]);
        $delCajero = $this->cajero()->cajaAbierta()->first();
        $delAdmin = $this->admin()->cajaAbierta()->first();

        $this->actingAs($this->cajero())
            ->get('/caja')
            ->assertOk()
            ->assertSee('Caja abierta #'.$delCajero->id)
            ->assertSee('Caja #'.$delCajero->id)
            ->assertDontSee('Caja #'.$delAdmin->id)
            ->assertSee('Caja</a>', false);

        $this->actingAs($this->admin())
            ->get('/caja')
            ->assertOk()
            ->assertSee('Caja #'.$delCajero->id)
            ->assertSee('Caja #'.$delAdmin->id);
    }

    public function test_sin_caja_muestra_el_formulario_de_apertura(): void
    {
        $this->actingAs($this->cajero())
            ->get('/caja')
            ->assertOk()
            ->assertSee('Abrir caja')
            ->assertSee('Todavía no hay cajas.');
    }

    public function test_el_pos_avisa_cuando_no_hay_caja_abierta(): void
    {
        $this->actingAs($this->cajero())
            ->get('/pos')
            ->assertOk()
            ->assertSee('No tiene una caja abierta')
            ->assertSee('Abrir caja');

        $this->actingAs($this->cajero())->post('/caja', ['base_inicial' => 50000]);

        $this->actingAs($this->cajero())
            ->get('/pos')
            ->assertOk()
            ->assertDontSee('No tiene una caja abierta')
            ->assertDontSee('Abrir caja');
    }

    private function abrirCaja(Usuario $usuario, int $base = 100000): Caja
    {
        $this->actingAs($usuario)->post('/caja', ['base_inicial' => $base])->assertSessionHasNoErrors();

        return $usuario->cajaAbierta()->firstOrFail();
    }

    // 2 Café americano + 1 Hamburguesa = $ 39.270
    private function venta(int $codigoMedio = MedioPago::EFECTIVO): array
    {
        return [
            'cliente_id' => Cliente::where('numero_identificacion', '222222222222')->value('id'),
            'medio_pago_id' => MedioPago::where('codigo_dian', $codigoMedio)->value('id'),
            'recibido' => $codigoMedio === MedioPago::EFECTIVO ? 50000 : 39270,
            'items' => [
                ['producto_id' => Producto::where('codigo', 'BEB-001')->value('id'), 'cantidad' => 2],
                ['producto_id' => Producto::where('codigo', 'PLA-002')->value('id'), 'cantidad' => 1],
            ],
        ];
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

    public function test_el_cajero_cierra_su_caja(): void
    {
        $this->freezeTime();
        $caja = $this->abrirCaja($this->cajero());

        $this->actingAs($this->cajero())
            ->post('/caja/'.$caja->id.'/cerrar')
            ->assertRedirect('/caja/'.$caja->id)
            ->assertSessionHasNoErrors();

        $caja->refresh();
        $this->assertSame(now()->format('Y-m-d H:i:s'), $caja->cerrada_en->format('Y-m-d H:i:s'));
        $this->assertSame("Caja #{$caja->id} cerrada el ".now()->format('d/m/Y H:i').'.', session('estado'));
        $this->assertNull($this->cajero()->cajaAbierta()->first());
    }

    public function test_con_la_caja_cerrada_no_vende(): void
    {
        Http::fake();
        $caja = $this->abrirCaja($this->cajero());
        $this->actingAs($this->cajero())->post('/caja/'.$caja->id.'/cerrar')->assertSessionHasNoErrors();

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('caja');

        $this->assertSame(0, Venta::count());
        $this->assertSame(990000001, Configuracion::actual()->siguiente_numero);
        Http::assertNothingSent();
    }

    public function test_despues_de_cerrar_puede_abrir_otra_caja(): void
    {
        $caja = $this->abrirCaja($this->cajero());
        $this->actingAs($this->cajero())->post('/caja/'.$caja->id.'/cerrar')->assertSessionHasNoErrors();

        $nueva = $this->abrirCaja($this->cajero(), 50000);

        $this->assertNotEquals($caja->id, $nueva->id);
        $this->assertSame(2, Caja::count());
        $this->assertSame(1, Caja::whereNull('cerrada_en')->count());
    }

    public function test_otro_cajero_no_ve_ni_cierra_la_caja(): void
    {
        $caja = $this->abrirCaja($this->cajero());
        $otro = Usuario::factory()->create();

        $this->actingAs($otro)->get('/caja/'.$caja->id)->assertForbidden();
        $this->actingAs($otro)->post('/caja/'.$caja->id.'/cerrar')->assertForbidden();

        $this->assertNull($caja->fresh()->cerrada_en);
    }

    public function test_el_admin_cierra_la_caja_del_cajero(): void
    {
        $caja = $this->abrirCaja($this->cajero());

        $this->actingAs($this->admin())->get('/caja/'.$caja->id)->assertOk()->assertSee('Cerrar caja');

        $this->actingAs($this->admin())
            ->post('/caja/'.$caja->id.'/cerrar')
            ->assertRedirect('/caja/'.$caja->id)
            ->assertSessionHasNoErrors();

        $this->assertNotNull($caja->fresh()->cerrada_en);
    }

    public function test_una_caja_cerrada_no_se_cierra_otra_vez(): void
    {
        $caja = $this->abrirCaja($this->cajero());
        $this->actingAs($this->cajero())->post('/caja/'.$caja->id.'/cerrar');
        $cerrada = $caja->fresh()->cerrada_en;

        $this->actingAs($this->cajero())
            ->from('/caja/'.$caja->id)
            ->post('/caja/'.$caja->id.'/cerrar')
            ->assertRedirect('/caja/'.$caja->id)
            ->assertSessionHasErrors('caja');

        $this->assertEquals($cerrada, $caja->fresh()->cerrada_en);

        $this->actingAs($this->cajero())
            ->get('/caja/'.$caja->id)
            ->assertOk()
            ->assertSee('Cerrada')
            ->assertDontSee('Cerrar caja');
    }

    public function test_resumen_con_totales_por_medio_de_pago_y_documentos(): void
    {
        Http::fakeSequence('apidian.test/*')
            ->push($this->respuestaAceptada())
            ->push($this->respuestaAceptada())
            ->push(['message' => 'Server Error'], 500);
        $caja = $this->abrirCaja($this->cajero());

        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta())->assertJsonPath('estado', 'aceptada');
        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta())->assertJsonPath('estado', 'aceptada');
        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta(49))->assertJsonPath('estado', 'error');

        $this->actingAs($this->cajero())
            ->get('/caja/'.$caja->id)
            ->assertOk()
            ->assertSeeInOrder(['Efectivo', '$ 78.540', 'Tarjeta débito', '$ 39.270', 'Tarjeta crédito', 'Transferencia'])
            ->assertSee('$ 117.810')
            ->assertSee('$ 178.540')
            ->assertSee('SETP990000001')
            ->assertSee('SETP990000003')
            ->assertSee('Error')
            ->assertSee('bg-orange-50', false)
            ->assertSee('Hay 1 documento sin aceptar en la DIAN.')
            ->assertSee('Imprimir')
            ->assertSee('Cerrar caja');

        $caja->ventas()->orderBy('id')->first()->update(['estado' => Venta::ENVIADA]);

        $this->actingAs($this->cajero())
            ->get('/caja/'.$caja->id)
            ->assertOk()
            ->assertSee('Hay 2 documentos sin aceptar en la DIAN.')
            ->assertSee('$ 117.810');
    }
}
