<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_invitado_va_a_la_pantalla_de_ingreso(): void
    {
        $this->get('/pos')->assertRedirect('/ingresar');
        $this->get('/ingresar')->assertOk()->assertSee('Ingresar');
    }

    public function test_admin_ingresa_con_el_usuario_del_seeder(): void
    {
        $this->post('/ingresar', ['email' => 'admin@pos.test', 'password' => 'admin123'])
            ->assertRedirect('/pos');

        $this->assertAuthenticatedAs(Usuario::where('email', 'admin@pos.test')->first());
    }

    public function test_cajero_ingresa_con_el_usuario_del_seeder(): void
    {
        $this->post('/ingresar', ['email' => 'cajero@pos.test', 'password' => 'cajero123'])
            ->assertRedirect('/pos');

        $this->assertAuthenticatedAs(Usuario::where('email', 'cajero@pos.test')->first());
    }

    public function test_contrasena_equivocada_no_ingresa(): void
    {
        $this->from('/ingresar')
            ->post('/ingresar', ['email' => 'admin@pos.test', 'password' => 'otra'])
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_usuario_inactivo_no_ingresa(): void
    {
        Usuario::factory()->inactivo()->create(['email' => 'inactivo@pos.test', 'password' => 'clave123']);

        $this->post('/ingresar', ['email' => 'inactivo@pos.test', 'password' => 'clave123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_usuario_desactivado_con_sesion_abierta_sale_y_no_vende(): void
    {
        $cajero = Usuario::where('email', 'cajero@pos.test')->first();
        $this->actingAs($cajero)->get('/pos')->assertOk();

        $cajero->update(['activo' => false]);

        $this->get('/pos')->assertRedirect('/ingresar');
        $this->assertGuest();

        $this->actingAs($cajero->fresh())->postJson('/ventas', [])->assertUnauthorized();
    }

    public function test_solo_el_admin_entra_a_configuracion(): void
    {
        $cajero = Usuario::where('email', 'cajero@pos.test')->first();
        $admin = Usuario::where('email', 'admin@pos.test')->first();

        $this->actingAs($cajero)->get('/configuracion')->assertForbidden();
        $this->actingAs($cajero)->get('/pos')->assertOk()->assertDontSee('Configuración</a>', false);

        $this->actingAs($admin)->get('/configuracion')->assertOk();
    }

    public function test_salir_cierra_la_sesion(): void
    {
        $this->actingAs(Usuario::where('email', 'cajero@pos.test')->first())
            ->post('/salir')
            ->assertRedirect('/ingresar');

        $this->assertGuest();
    }
}
