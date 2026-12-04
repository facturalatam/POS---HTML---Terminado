<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
