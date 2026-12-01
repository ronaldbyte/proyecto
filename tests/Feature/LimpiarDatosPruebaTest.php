<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LimpiarDatosPruebaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_la_opcion_de_limpiar_datos_de_prueba_no_existe_en_respaldo(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();

        $respuesta = $this->actingAs($jefatura)->get('/jefatura/respaldo');
        $respuesta->assertOk();
        $respuesta->assertDontSee('Limpiar datos de prueba');
        $respuesta->assertDontSee('Limpiar sistema y dejar solo Jefatura');

        $this->actingAs($jefatura)->post('/jefatura/respaldo/limpiar')->assertNotFound();
    }
}
