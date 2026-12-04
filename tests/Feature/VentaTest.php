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
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VentaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->abrirCaja($this->cajero());
    }

    private function cajero(): Usuario
    {
        return Usuario::where('email', 'cajero@pos.test')->firstOrFail();
    }

    private function abrirCaja(Usuario $usuario): Caja
    {
        return Caja::create([
            'usuario_id' => $usuario->id,
            'base_inicial' => 100000,
            'abierta_en' => now(),
        ]);
    }

    // 2 Café americano + 1 Hamburguesa, en efectivo con $ 50.000
    private function venta(array $cambios = []): array
    {
        return array_merge([
            'cliente_id' => Cliente::where('numero_identificacion', '222222222222')->value('id'),
            'medio_pago_id' => MedioPago::where('codigo_dian', MedioPago::EFECTIVO)->value('id'),
            'recibido' => 50000,
            'items' => [
                ['producto_id' => Producto::where('codigo', 'BEB-001')->value('id'), 'cantidad' => 2],
                ['producto_id' => Producto::where('codigo', 'PLA-002')->value('id'), 'cantidad' => 1],
            ],
        ], $cambios);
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
            'QRStr' => 'NumFac: SETP990000001',
            'urlinvoicepdf' => 'FES-SETP990000001.pdf',
            'urlinvoicexml' => 'FES-SETP990000001.xml',
        ];
    }

    public function test_venta_aceptada_queda_guardada_con_detalle_totales_y_cufe(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);
        Configuracion::actual()->update(['nit_emisor' => '900111222']);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertCreated()
            ->assertJsonPath('numero', 'SETP990000001')
            ->assertJsonPath('estado', 'aceptada')
            ->assertJsonPath('cufe', 'cufe-de-prueba')
            ->assertJsonPath('siguiente', 'SETP990000002');

        $venta = Venta::with(['detalles', 'medioPago'])->sole();
        $this->assertSame(990000001, $venta->numero);
        $this->assertSame('33000.00', $venta->subtotal);
        $this->assertSame('6270.00', $venta->iva);
        $this->assertSame('39270.00', $venta->total);
        $this->assertSame('50000.00', $venta->recibido);
        $this->assertSame('10730.00', $venta->cambio);
        $this->assertEquals($this->cajero()->id, $venta->usuario_id);
        $this->assertSame(MedioPago::EFECTIVO, $venta->medioPago->codigo_dian);
        $this->assertSame('cufe-de-prueba', $venta->cufe);
        $this->assertSame('Documento procesado', $venta->mensaje);
        $this->assertSame('https://apidian.test/api/download/900111222/FES-SETP990000001.pdf', $venta->url_pdf);
        $this->assertCount(2, $venta->detalles);
        $this->assertSame('1710.00', $venta->detalles->firstWhere('codigo', 'BEB-001')->iva);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://apidian.test/api/ubl2.1/invoice'
                && $request->hasHeader('Authorization', 'Bearer token-de-prueba')
                && $request['number'] === 990000001
                && $request['prefix'] === 'SETP'
                && $request['payment_form']['payment_method_id'] === MedioPago::EFECTIVO
                && $request['legal_monetary_totals']['line_extension_amount'] === '33000.00'
                && $request['tax_totals'][0]['tax_amount'] === '6270.00'
                && $request['legal_monetary_totals']['payable_amount'] === '39270.00'
                && count($request['invoice_lines']) === 2;
        });
    }

    public function test_ventas_seguidas_toman_consecutivos_distintos(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);
        $admin = Usuario::where('email', 'admin@pos.test')->first();
        $this->abrirCaja($admin);

        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta())->assertJsonPath('numero', 'SETP990000001');
        $this->actingAs($admin)->postJson('/ventas', $this->venta())->assertJsonPath('numero', 'SETP990000002');

        $this->assertSame([990000001, 990000002], Venta::orderBy('id')->pluck('numero')->all());
        $this->assertSame(990000003, Configuracion::actual()->siguiente_numero);
    }

    public function test_con_test_set_id_envia_al_set_de_pruebas_y_consulta_el_estado(): void
    {
        Configuracion::actual()->update(['test_set_id' => 'set-123']);
        Http::fake([
            'apidian.test/api/ubl2.1/invoice/*' => Http::response([
                'success' => true,
                'message' => 'Documento enviado al set de pruebas',
                'ResponseDian' => ['Envelope' => ['Body' => ['SendTestSetAsyncResponse' => ['SendTestSetAsyncResult' => [
                    'ErrorMessageList' => [],
                    'ZipKey' => 'zip-456',
                ]]]]],
                'cufe' => 'cufe-de-prueba',
            ]),
            'apidian.test/api/ubl2.1/status/zip/*' => Http::response([
                'message' => 'Consulta generada con éxito',
                'ResponseDian' => ['Envelope' => ['Body' => ['GetStatusZipResponse' => ['GetStatusZipResult' => ['DianResponse' => [
                    'IsValid' => 'true',
                    'StatusCode' => '00',
                    'StatusDescription' => 'Procesado Correctamente.',
                ]]]]]],
            ]),
        ]);

        $respuesta = $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertCreated()
            ->assertJsonPath('estado', 'enviada')
            ->assertJsonPath('zip_key', 'zip-456');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://apidian.test/api/ubl2.1/invoice/set-123');

        $this->actingAs($this->cajero())
            ->postJson('/ventas/'.$respuesta->json('id').'/estado')
            ->assertOk()
            ->assertJsonPath('estado', 'aceptada');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://apidian.test/api/ubl2.1/status/zip/zip-456');
        $this->assertSame('zip-456', Venta::sole()->zip_key);
    }

    public function test_si_el_api_falla_la_venta_queda_guardada_con_el_error(): void
    {
        Http::fake(['apidian.test/*' => Http::response(['message' => 'Server Error'], 500)]);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertCreated()
            ->assertJsonPath('estado', 'error')
            ->assertJsonPath('puede_reenviar', true);

        $venta = Venta::sole();
        $this->assertSame(Venta::ERROR, $venta->estado);
        $this->assertNotEmpty($venta->mensaje);
        $this->assertSame(990000002, Configuracion::actual()->siguiente_numero);
    }

    public function test_si_no_hay_conexion_la_venta_queda_guardada_con_el_error(): void
    {
        Http::fake(['apidian.test/*' => Http::failedConnection()]);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertCreated()
            ->assertJsonPath('estado', 'error');

        $this->assertStringContainsString('No se pudo conectar con el API', Venta::sole()->mensaje);
    }

    public function test_reenviar_usa_el_mismo_numero(): void
    {
        Http::fakeSequence('apidian.test/*')
            ->push(['message' => 'Server Error'], 500)
            ->push($this->respuestaAceptada());

        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta())->assertJsonPath('estado', 'error');
        $venta = Venta::sole();

        $this->actingAs($this->cajero())
            ->post('/ventas/'.$venta->id.'/reenviar')
            ->assertRedirect('/ventas/'.$venta->id);

        $venta->refresh();
        $this->assertSame(Venta::ACEPTADA, $venta->estado);
        $this->assertSame(990000001, $venta->numero);
        $this->assertSame(2, $venta->intentos);
        $this->assertSame('cufe-de-prueba', $venta->cufe);
        $this->assertSame(990000002, Configuracion::actual()->siguiente_numero);

        Http::assertSentCount(2);
        $numeros = collect(Http::recorded())->map(fn ($par) => $par[0]['number'])->unique()->values()->all();
        $this->assertSame([990000001], $numeros);
    }

    public function test_venta_aceptada_no_se_reenvia(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);

        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta());
        $venta = Venta::sole();

        $this->actingAs($this->cajero())
            ->from('/ventas/'.$venta->id)
            ->post('/ventas/'.$venta->id.'/reenviar')
            ->assertSessionHasErrors('venta');

        Http::assertSentCount(1);
    }

    public function test_venta_pendiente_en_envio_no_se_reenvia(): void
    {
        Http::fake(['apidian.test/*' => Http::response(['message' => 'Server Error'], 500)]);

        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta());
        $venta = Venta::sole();
        $venta->update(['estado' => Venta::PENDIENTE, 'enviada_en' => now()]);

        $this->actingAs($this->cajero())
            ->from('/ventas/'.$venta->id)
            ->post('/ventas/'.$venta->id.'/reenviar')
            ->assertSessionHasErrors('venta');

        Http::assertSentCount(1);

        $this->travel(5)->minutes();
        $this->assertTrue($venta->fresh()->puedeReenviarse());
    }

    public function test_sin_nit_guarda_el_archivo_y_arma_el_enlace_al_mostrarlo(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertJsonPath('url_pdf', null);

        $venta = Venta::sole();
        $this->assertSame('FES-SETP990000001.pdf', $venta->url_pdf);

        Configuracion::actual()->update(['nit_emisor' => '900111222']);
        $this->assertSame('https://apidian.test/api/download/900111222/FES-SETP990000001.pdf', $venta->enlacePdf());
    }

    public function test_respuesta_sin_resultado_de_la_dian_queda_en_error_y_se_reenvia(): void
    {
        Http::fake(['apidian.test/*' => Http::response('<html>Mantenimiento</html>', 200)]);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertJsonPath('estado', 'error')
            ->assertJsonPath('puede_reenviar', true);
    }

    public function test_el_precio_lo_pone_el_servidor(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);

        $datos = $this->venta();
        $datos['items'][0]['precio'] = 1;
        $datos['total'] = 10;

        $this->actingAs($this->cajero())->postJson('/ventas', $datos)->assertCreated();

        $this->assertSame('39270.00', Venta::sole()->total);
    }

    public function test_efectivo_menor_al_total_no_guarda_la_venta(): void
    {
        Http::fake();

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta(['recibido' => 30000]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recibido');

        $this->assertSame(0, Venta::count());
        $this->assertSame(990000001, Configuracion::actual()->siguiente_numero);
        Http::assertNothingSent();
    }

    public function test_tarjeta_cobra_el_total_exacto(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta([
                'medio_pago_id' => MedioPago::where('codigo_dian', 48)->value('id'),
                'recibido' => null,
            ]))
            ->assertCreated();

        $venta = Venta::sole();
        $this->assertSame('39270.00', $venta->recibido);
        $this->assertSame('0.00', $venta->cambio);
        Http::assertSent(fn (Request $r) => $r['payment_form']['payment_method_id'] === 48);
    }

    public function test_sin_caja_abierta_no_vende(): void
    {
        Http::fake();
        Caja::query()->update(['cerrada_en' => now()]);

        $this->actingAs($this->cajero())
            ->postJson('/ventas', $this->venta())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('caja');

        $this->assertSame(0, Venta::count());
        $this->assertSame(990000001, Configuracion::actual()->siguiente_numero);
        Http::assertNothingSent();
    }

    public function test_la_caja_de_otro_usuario_no_sirve_para_vender(): void
    {
        Http::fake();
        $admin = Usuario::where('email', 'admin@pos.test')->first();

        $this->actingAs($admin)
            ->postJson('/ventas', $this->venta())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('caja');

        $this->assertSame(0, Venta::count());
        Http::assertNothingSent();
    }

    public function test_la_venta_queda_ligada_a_la_caja(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);
        $caja = $this->cajero()->cajaAbierta()->first();

        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta())->assertCreated();

        $venta = Venta::sole();
        $this->assertEquals($caja->id, $venta->caja_id);
        $this->assertSame('39270.00', $venta->total);

        $this->actingAs($this->cajero())
            ->get('/ventas/'.$venta->id)
            ->assertOk()
            ->assertSee('Caja #'.$caja->id);
    }

    public function test_el_token_no_llega_al_navegador(): void
    {
        $this->actingAs($this->cajero())
            ->get('/pos')
            ->assertOk()
            ->assertSee('BEB-001')
            ->assertDontSee('token-de-prueba');
    }

    public function test_listado_y_detalle_de_ventas(): void
    {
        Http::fake(['apidian.test/*' => Http::response($this->respuestaAceptada())]);
        $this->actingAs($this->cajero())->postJson('/ventas', $this->venta());
        $venta = Venta::sole();

        $this->actingAs($this->cajero())
            ->get('/ventas')
            ->assertOk()
            ->assertSee('SETP990000001')
            ->assertSee('Aceptada');

        $this->actingAs($this->cajero())
            ->get('/ventas/'.$venta->id)
            ->assertOk()
            ->assertSee('cufe-de-prueba')
            ->assertSee('Café americano')
            ->assertDontSee('token-de-prueba');
    }
}
