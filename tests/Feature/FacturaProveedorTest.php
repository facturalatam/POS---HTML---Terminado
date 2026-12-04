<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacturaProveedorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const ENLACE = 'https://catalogo-vpfe.dian.gov.co/User/AuthToken?pk=10910094|900111222&rk=900111222&token=abc';

    private function admin(): Usuario
    {
        return Usuario::where('email', 'admin@pos.test')->firstOrFail();
    }

    private function cajero(): Usuario
    {
        return Usuario::where('email', 'cajero@pos.test')->firstOrFail();
    }

    private function guardarEnlace(): void
    {
        Configuracion::actual()->update(['enlace_dian' => self::ENLACE]);
    }

    private function rango(): array
    {
        return [
            'fecha_desde' => now()->subDays(10)->format('Y-m-d'),
            'fecha_hasta' => now()->format('Y-m-d'),
        ];
    }

    public function test_el_admin_inicia_la_consulta_por_rango_de_fechas(): void
    {
        Http::fake(['apidian.test/api/scrape' => Http::response([
            'success' => true,
            'jobId' => 'job-1',
            'statusUrl' => 'https://apidian.test/api/jobs/job-1',
        ])]);
        $this->guardarEnlace();
        $rango = $this->rango();

        $this->actingAs($this->admin())
            ->post('/facturas-proveedores', $rango)
            ->assertRedirect(route('facturas-proveedores.index', [
                'consulta' => 'job-1',
                'desde' => $rango['fecha_desde'],
                'hasta' => $rango['fecha_hasta'],
            ]));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://apidian.test/api/scrape'
            && $r->method() === 'POST'
            && $r->hasHeader('X-Api-Key', 'clave-de-prueba')
            && $r['tipo'] === 'Received'
            && $r['fechaDesde'] === $rango['fecha_desde']
            && $r['fechaHasta'] === $rango['fecha_hasta']
            && $r['async'] === true
            && $r['url'] === self::ENLACE);
    }

    public function test_la_consulta_en_curso_se_muestra_y_se_recarga(): void
    {
        Http::fake(['apidian.test/api/jobs/job-1' => Http::response(['jobId' => 'job-1', 'status' => 'processing'])]);
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores?consulta=job-1&desde=2026-11-01&hasta=2026-11-30')
            ->assertOk()
            ->assertSee('Consultando en la DIAN…')
            ->assertSee('La consulta del 01/11/2026 al 30/11/2026 sigue en curso')
            ->assertSee('location.reload()', false);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://apidian.test/api/jobs/job-1'
            && $r->method() === 'GET'
            && $r->hasHeader('X-Api-Key', 'clave-de-prueba'));
    }

    public function test_la_consulta_terminada_lista_las_facturas_con_el_total_del_rango(): void
    {
        Http::fake(['apidian.test/api/jobs/job-1' => Http::response([
            'jobId' => 'job-1',
            'status' => 'completed',
            'result' => ['documents' => [
                [
                    'nitEmisor' => '900123456',
                    'nombreEmisor' => 'Distribuidora Andina SAS',
                    'prefijo' => 'FV',
                    'numero' => '1001',
                    'fechaEmision' => '2026-11-03',
                    'cufe' => 'cufe-proveedor-1',
                    'total' => '1.190.000,00',
                    'status' => 'Aprobado',
                ],
                [
                    'nitEmisor' => '800987654',
                    'nombreEmisor' => 'Lácteos del Valle Ltda',
                    'numero' => 'LV77',
                    'fechaEmision' => '15/11/2026',
                    'cufe' => 'cufe-proveedor-2',
                    'valorTotal' => 59500.5,
                ],
            ]],
        ])]);
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores?consulta=job-1&desde=2026-11-01&hasta=2026-11-30')
            ->assertOk()
            ->assertDontSee('sigue en curso')
            ->assertSee('900123456')
            ->assertSee('Distribuidora Andina SAS')
            ->assertSee('FV1001')
            ->assertSee('03/11/2026')
            ->assertSee('cufe-proveedor-1')
            ->assertSee('800987654')
            ->assertSee('Lácteos del Valle Ltda')
            ->assertSee('LV77')
            ->assertSee('15/11/2026')
            ->assertSee('cufe-proveedor-2')
            ->assertSee('$ 1.190.000')
            ->assertSee('$ 59.500,50')
            ->assertSee('$ 1.249.500,50')
            ->assertDontSee('location.reload()', false);
    }

    public function test_la_consulta_terminada_sin_facturas_muestra_el_estado_vacio(): void
    {
        Http::fake(['apidian.test/api/jobs/job-1' => Http::response(['status' => 'completed', 'result' => ['documents' => []]])]);
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores?consulta=job-1')
            ->assertOk()
            ->assertSee('La DIAN no tiene facturas recibidas en ese rango.')
            ->assertSee('$ 0');
    }

    public function test_el_enlace_vencido_muestra_el_motivo_en_espanol(): void
    {
        Http::fake(['apidian.test/api/jobs/job-1' => Http::response([
            'jobId' => 'job-1',
            'status' => 'failed',
            'error' => 'Token expirado: solicite un nuevo acceso.',
        ])]);
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores?consulta=job-1')
            ->assertOk()
            ->assertSee('El enlace de la DIAN venció')
            ->assertSee('Token expirado')
            ->assertDontSee('location.reload()', false);
    }

    public function test_si_el_api_falla_al_iniciar_la_consulta_se_muestra_el_motivo(): void
    {
        Http::fake(['apidian.test/api/scrape' => Http::response(['message' => 'Server Error'], 500)]);
        $this->guardarEnlace();
        $rango = $this->rango();

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores')
            ->post('/facturas-proveedores', $rango)
            ->assertRedirect(route('facturas-proveedores.index', ['desde' => $rango['fecha_desde'], 'hasta' => $rango['fecha_hasta']]))
            ->assertSessionHasErrors(['consulta' => 'El API respondió con HTTP 500: Server Error']);
    }

    public function test_sin_conexion_con_el_api_se_muestra_el_motivo(): void
    {
        Http::fake(['apidian.test/api/scrape' => Http::failedConnection()]);
        $this->guardarEnlace();
        $rango = $this->rango();

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores')
            ->post('/facturas-proveedores', $rango)
            ->assertRedirect(route('facturas-proveedores.index', ['desde' => $rango['fecha_desde'], 'hasta' => $rango['fecha_hasta']]))
            ->assertSessionHasErrors('consulta');

        $this->assertStringStartsWith('No se pudo conectar con el API', session('errors')->first('consulta'));
    }

    public function test_un_error_no_vuelve_a_la_consulta_anterior(): void
    {
        Http::fake(['apidian.test/api/scrape' => Http::response(['message' => 'Server Error'], 500)]);
        $this->guardarEnlace();
        $rango = $this->rango();

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores?consulta=job-1&desde=2026-11-01&hasta=2026-11-30')
            ->post('/facturas-proveedores', $rango)
            ->assertRedirect(route('facturas-proveedores.index', ['desde' => $rango['fecha_desde'], 'hasta' => $rango['fecha_hasta']]))
            ->assertSessionHasErrors('consulta');

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores?consulta=job-1&desde=2026-11-01&hasta=2026-11-30')
            ->post('/facturas-proveedores', ['fecha_desde' => $rango['fecha_hasta'], 'fecha_hasta' => $rango['fecha_desde']])
            ->assertRedirect(route('facturas-proveedores.index'))
            ->assertSessionHasErrors('fecha_hasta');
    }

    public function test_sin_enlace_no_llama_al_api(): void
    {
        Http::fake();

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores')
            ->post('/facturas-proveedores', $this->rango())
            ->assertRedirect('/facturas-proveedores')
            ->assertSessionHasErrors('enlace');

        Http::assertNothingSent();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores')
            ->assertOk()
            ->assertSee('Falta el enlace de la DIAN');
    }

    public function test_la_fecha_final_no_puede_ser_anterior_a_la_inicial(): void
    {
        Http::fake();
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores')
            ->post('/facturas-proveedores', [
                'fecha_desde' => now()->format('Y-m-d'),
                'fecha_hasta' => now()->subDay()->format('Y-m-d'),
            ])
            ->assertRedirect('/facturas-proveedores')
            ->assertSessionHasErrors('fecha_hasta');

        Http::assertNothingSent();
    }

    public function test_una_fecha_en_forma_de_arreglo_da_aviso_de_validacion(): void
    {
        Http::fake();
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores')
            ->post('/facturas-proveedores', ['fecha_desde' => ['x'], 'fecha_hasta' => now()->format('Y-m-d')])
            ->assertRedirect('/facturas-proveedores')
            ->assertSessionHasErrors('fecha_desde')
            ->assertSessionDoesntHaveErrors('fecha_hasta');

        $this->actingAs($this->admin())
            ->from('/facturas-proveedores')
            ->post('/facturas-proveedores', ['fecha_desde' => now()->format('Y-m-d'), 'fecha_hasta' => ['x']])
            ->assertSessionHasErrors('fecha_hasta');

        Http::assertNothingSent();
    }

    public function test_la_nota_credito_resta_del_total_del_rango(): void
    {
        Http::fake(['apidian.test/api/jobs/job-1' => Http::response([
            'status' => 'completed',
            'documents' => [
                ['nitEmisor' => '900123456', 'nombreEmisor' => 'Distribuidora Andina SAS', 'tipoDocumento' => 'Factura electrónica', 'numero' => 'FV1', 'cufe' => 'cufe-1', 'total' => 100000],
                ['nitEmisor' => '900123456', 'nombreEmisor' => 'Distribuidora Andina SAS', 'tipoDocumento' => 'Nota crédito electrónica', 'numero' => 'NC1', 'cufe' => 'cude-1', 'total' => 40000],
            ],
        ])]);
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores?consulta=job-1')
            ->assertOk()
            ->assertSee('Nota crédito electrónica')
            ->assertSee('$ -40.000')
            ->assertSee('$ 60.000');
    }

    public function test_el_cajero_no_ve_las_facturas_de_proveedores(): void
    {
        Http::fake();
        $this->guardarEnlace();

        $this->actingAs($this->cajero())->get('/facturas-proveedores')->assertForbidden();
        $this->actingAs($this->cajero())->post('/facturas-proveedores', $this->rango())->assertForbidden();

        $this->actingAs($this->cajero())
            ->get('/pos')
            ->assertOk()
            ->assertDontSee('Facturas de proveedores')
            ->assertDontSee('catalogo-vpfe.dian.gov.co');

        Http::assertNothingSent();
    }

    public function test_la_pagina_no_muestra_la_clave_del_api(): void
    {
        Http::fake(['apidian.test/api/jobs/job-1' => Http::response(['status' => 'processing'])]);
        $this->guardarEnlace();

        $this->actingAs($this->admin())
            ->get('/facturas-proveedores?consulta=job-1')
            ->assertOk()
            ->assertDontSee('clave-de-prueba');

        $this->actingAs($this->admin())
            ->get('/configuracion')
            ->assertOk()
            ->assertDontSee('clave-de-prueba');
    }
}
