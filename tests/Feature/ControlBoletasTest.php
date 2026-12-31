<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlBoletasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_jefatura_registra_el_clic_de_impresion_y_lo_ve_en_el_control(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();
        $docente = Usuario::where('codigo', 'DOC001')->firstOrFail()->docente;
        $gestion = '2026-2027';

        $this->actingAs($jefatura)
            ->postJson(route('jefatura.boletas.imprimir', $docente), ['gestion' => $gestion])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $registro = Auditoria::query()
            ->where('accion', 'registrar_entrega_boleta')
            ->where('entidad', 'boleta')
            ->where('entidad_id', $docente->id)
            ->firstOrFail();
        $this->assertSame($gestion, $registro->datos_nuevos['gestion']);

        $this->actingAs($jefatura)
            ->get(route('jefatura.boletas', ['gestion' => $gestion]))
            ->assertOk()
            ->assertSee($docente->nombre_completo)
            ->assertSee('Entregada')
            ->assertSee('id="total-entregadas">1', false);
    }

    public function test_un_docente_no_puede_registrar_una_boleta_como_entregada(): void
    {
        $docenteUsuario = Usuario::where('codigo', 'DOC001')->firstOrFail();
        $docente = $docenteUsuario->docente;

        $this->actingAs($docenteUsuario)
            ->postJson(route('jefatura.boletas.imprimir', $docente), ['gestion' => '2026-2027'])
            ->assertForbidden();

        $this->assertSame(0, Auditoria::query()->where('accion', 'registrar_entrega_boleta')->count());
    }
}