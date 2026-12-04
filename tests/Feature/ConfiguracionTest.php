<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): Usuario
    {
        return Usuario::where('email', 'admin@pos.test')->firstOrFail();
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'nit_emisor' => '900111222',
            'prefijo' => 'fe',
            'resolucion' => '18764000000001',
            'siguiente_numero' => 1,
            'test_set_id' => 'set-123',
            'enviar_correo' => '1',
        ], $cambios);
    }

    public function test_el_admin_guarda_la_configuracion(): void
    {
        $this->actingAs($this->admin())
            ->put('/configuracion', $this->datos())
            ->assertRedirect('/configuracion')
            ->assertSessionHasNoErrors();

        $configuracion = Configuracion::actual();
        $this->assertSame('900111222', $configuracion->nit_emisor);
        $this->assertSame('FE', $configuracion->prefijo);
        $this->assertSame('18764000000001', $configuracion->resolucion);
        $this->assertSame(1, $configuracion->siguiente_numero);
        $this->assertSame('set-123', $configuracion->test_set_id);
        $this->assertTrue($configuracion->enviar_correo);
        $this->assertSame(1, Configuracion::count());
    }

    public function test_no_acepta_un_numero_ya_usado(): void
    {
        Http::fake(['apidian.test/*' => Http::response(['success' => true, 'ResponseDian' => ['IsValid' => 'true']])]);
        Caja::create(['usuario_id' => $this->admin()->id, 'base_inicial' => 0, 'abierta_en' => now()]);

        $this->actingAs($this->admin())->postJson('/ventas', [
            'cliente_id' => Cliente::value('id'),
            'medio_pago_id' => MedioPago::where('codigo_dian', 47)->value('id'),
            'items' => [['producto_id' => Producto::value('id'), 'cantidad' => 1]],
        ])->assertCreated();

        $this->actingAs($this->admin())
            ->from('/configuracion')
            ->put('/configuracion', $this->datos(['prefijo' => 'SETP', 'siguiente_numero' => 990000001]))
            ->assertRedirect('/configuracion')
            ->assertSessionHasErrors('siguiente_numero');

        $this->assertSame(990000002, Configuracion::actual()->siguiente_numero);
    }

    public function test_el_cajero_no_cambia_la_configuracion(): void
    {
        $this->actingAs(Usuario::where('email', 'cajero@pos.test')->first())
            ->put('/configuracion', $this->datos())
            ->assertForbidden();

        $this->assertSame('SETP', Configuracion::actual()->prefijo);
    }

    public function test_el_admin_guarda_el_enlace_de_la_dian_sin_cambiar_la_numeracion(): void
    {
        $enlace = 'https://catalogo-vpfe.dian.gov.co/User/AuthToken?pk=10910094|900111222&rk=900111222&token=abc';
        $numero = Configuracion::actual()->siguiente_numero;

        $this->actingAs($this->admin())
            ->put('/configuracion/enlace-dian', ['enlace_dian' => "  {$enlace}  "])
            ->assertRedirect('/configuracion')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('estado_enlace', 'Enlace de la DIAN guardado.');

        $configuracion = Configuracion::actual();
        $this->assertSame($enlace, $configuracion->enlace_dian);
        $this->assertSame($numero, $configuracion->siguiente_numero);

        $this->actingAs($this->admin())
            ->put('/configuracion/enlace-dian', ['enlace_dian' => ''])
            ->assertSessionHas('estado_enlace', 'Enlace de la DIAN eliminado.');

        $this->assertNull(Configuracion::actual()->enlace_dian);
    }

    public function test_no_acepta_un_enlace_de_otro_dominio(): void
    {
        $this->actingAs($this->admin())
            ->from('/configuracion')
            ->put('/configuracion/enlace-dian', ['enlace_dian' => 'https://dian.gov.co.otro.com/token=abc'])
            ->assertRedirect('/configuracion')
            ->assertSessionHasErrorsIn('enlaceDian', 'enlace_dian');

        $this->actingAs($this->admin())
            ->from('/configuracion')
            ->put('/configuracion/enlace-dian', ['enlace_dian' => 'http://catalogo-vpfe.dian.gov.co/User/AuthToken?token=abc'])
            ->assertSessionHasErrorsIn('enlaceDian', 'enlace_dian');

        foreach ([
            'https://evil.example\\@x.dian.gov.co/a',
            'https://evil.example@catalogo-vpfe.dian.gov.co/User/AuthToken?token=abc',
            'https://catalogo-vpfe.dian.gov.co.evil.example/a',
            "https://catalogo-vpfe.dian.gov.co/User/AuthToken?token=abc\nhttps://evil.example",
        ] as $enlace) {
            $this->actingAs($this->admin())
                ->from('/configuracion')
                ->put('/configuracion/enlace-dian', ['enlace_dian' => $enlace])
                ->assertSessionHasErrorsIn('enlaceDian', 'enlace_dian');
        }

        $this->assertNull(Configuracion::actual()->enlace_dian);
    }

    public function test_un_enlace_en_forma_de_arreglo_da_aviso_de_validacion(): void
    {
        $this->actingAs($this->admin())
            ->from('/configuracion')
            ->put('/configuracion/enlace-dian', ['enlace_dian' => ['x']])
            ->assertRedirect('/configuracion')
            ->assertSessionHasErrorsIn('enlaceDian', 'enlace_dian');

        $this->assertNull(Configuracion::actual()->enlace_dian);
    }

    public function test_el_cajero_no_cambia_el_enlace_de_la_dian(): void
    {
        $this->actingAs(Usuario::where('email', 'cajero@pos.test')->first())
            ->put('/configuracion/enlace-dian', ['enlace_dian' => 'https://catalogo-vpfe.dian.gov.co/User/AuthToken?token=abc'])
            ->assertForbidden();

        $this->assertNull(Configuracion::actual()->enlace_dian);
    }
}
