<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Docente;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Soporte\Constantes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlujoAprobacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_el_docente_avisa_a_ambos_directores_y_con_uno_pasa_a_jefatura(): void
    {
        $docenteUsuario = Usuario::where('codigo', 'DOC001')->first();
        $directorCarrera = Usuario::where('codigo', 'DIRC01')->first();
        $directorArea = Usuario::where('codigo', 'DIRA01')->first();

        $this->actingAs($docenteUsuario)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(20)->toDateString(),
            'fecha_fin' => now()->addDays(22)->toDateString(),
            'motivo' => 'Viaje académico institucional a un congreso.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::latest('id')->first();
        $this->assertSame(Constantes::ESTADO_PENDIENTE, $solicitud->estado);
        $this->assertEquals(3, $solicitud->dias_solicitados);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $directorCarrera->id,
            'tipo' => 'nueva_solicitud',
            'solicitud_id' => $solicitud->id,
        ]);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $directorArea->id,
            'tipo' => 'nueva_solicitud',
            'solicitud_id' => $solicitud->id,
        ]);

        $this->actingAs($directorCarrera)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->fresh()->estado);

        $this->from('/direccion/pendientes')->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/direccion/pendientes')->assertSessionHasErrors();

        $jefatura = Usuario::where('codigo', 'JEF001')->first();
        $this->actingAs($jefatura)->post('/jefatura/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/jefatura/solicitudes/pendientes');

        $this->assertSame(Constantes::ESTADO_APROBADA, $solicitud->fresh()->estado);
        $this->assertEquals(3, Docente::find($solicitud->docente_id)->dias_utilizados);
    }

    public function test_el_director_de_area_tambien_puede_pasar_al_docente_a_jefatura(): void
    {
        $docenteUsuario = Usuario::where('codigo', 'DOC001')->first();
        $directorArea = Usuario::where('codigo', 'DIRA01')->first();

        $this->actingAs($docenteUsuario)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(24)->toDateString(),
            'fecha_fin' => now()->addDays(25)->toDateString(),
            'motivo' => 'Permiso del docente revisado solo por el director de área.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::latest('id')->first();

        $this->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->fresh()->estado);
    }

    public function test_si_un_director_rechaza_al_docente_no_avanza(): void
    {
        $docenteUsuario = Usuario::where('codigo', 'DOC001')->first();
        $directorArea = Usuario::where('codigo', 'DIRA01')->first();

        $this->actingAs($docenteUsuario)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(26)->toDateString(),
            'fecha_fin' => now()->addDays(27)->toDateString(),
            'motivo' => 'Solicitud que será rechazada por dirección.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::latest('id')->first();

        $this->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'rechazada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_RECHAZADA, $solicitud->fresh()->estado);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $docenteUsuario->id,
            'tipo' => 'rechazada',
            'solicitud_id' => $solicitud->id,
        ]);
    }

    public function test_la_licencia_del_director_de_carrera_va_al_area_y_luego_a_jefatura(): void
    {
        $directorCarrera = Usuario::where('codigo', 'DIRC01')->first();
        $directorArea = Usuario::where('codigo', 'DIRA01')->first();

        $this->actingAs($directorCarrera)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(40)->toDateString(),
            'fecha_fin' => now()->addDays(41)->toDateString(),
            'motivo' => 'Permiso del director de carrera para un trámite institucional.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::latest('id')->first();
        $this->assertSame(Constantes::ESTADO_PENDIENTE_AREA, $solicitud->estado);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $directorArea->id,
            'tipo' => 'pendiente_area',
            'solicitud_id' => $solicitud->id,
        ]);

        $this->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'rechazada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_RECHAZADA, $solicitud->fresh()->estado);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $directorCarrera->id,
            'tipo' => 'rechazada',
            'solicitud_id' => $solicitud->id,
        ]);
    }

    public function test_el_director_de_area_va_directo_a_jefatura(): void
    {
        $directorArea = Usuario::where('codigo', 'DIRA01')->first();

        $this->actingAs($directorArea)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(30)->toDateString(),
            'fecha_fin' => now()->addDays(31)->toDateString(),
            'motivo' => 'Permiso personal del director de área.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::latest('id')->first();
        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->estado);
    }

    public function test_jefatura_no_puede_solicitar_licencia(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->first();
        $this->actingAs($jefatura)->get('/solicitudes/crear')->assertForbidden();
        $this->actingAs($jefatura)->get('/panel')->assertDontSee('Solicitar mi licencia');
    }

    public function test_el_consultor_no_puede_solicitar_licencia(): void
    {
        $consultor = Usuario::where('codigo', 'DOC004')->first();
        $this->actingAs($consultor)->get('/solicitudes/crear')->assertForbidden();
        $this->assertSame(0, $consultor->docente->dias_asignados);
    }

    public function test_el_docente_no_puede_aprobar(): void
    {
        $solicitud = Solicitud::where('estado', Constantes::ESTADO_PENDIENTE)->first();
        $docente = Usuario::where('codigo', 'DOC001')->first();

        $this->actingAs($docente)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertForbidden();
    }

    public function test_docente_de_direccion_de_area_su_solicitud_va_a_director_de_area_y_luego_a_jefatura(): void
    {
        $carreraDireccion = Carrera::where('codigo', 'DAT')->firstOrFail();
        $rolDocente = Rol::where('codigo', Constantes::ROL_DOCENTE)->firstOrFail();

        $usuarioDocente = Usuario::create([
            'codigo' => 'DOC_DAT01',
            'email' => 'docente.basicas@unsxx.bo',
            'ci' => '99887766',
            'contrasena' => 'password',
            'rol_id' => $rolDocente->id,
            'activo' => true,
        ]);

        $docente = Docente::create([
            'usuario_id' => $usuarioDocente->id,
            'nombres' => 'Profesor',
            'apellidos' => 'Materias Básicas',
            'cargo' => 'Docente Materias Básicas',
            'tipo_contrato' => Constantes::CONTRATO_TITULAR,
            'carrera_id' => $carreraDireccion->id,
            'area_id' => $carreraDireccion->area_id,
            'fecha_ingreso' => '2018-02-01',
        ]);

        $directorCarrera = Usuario::where('codigo', 'DIRC01')->first();
        $directorArea = Usuario::where('codigo', 'DIRA01')->first();
        $jefatura = Usuario::where('codigo', 'JEF001')->first();

        // 1. Docente envía solicitud
        $this->actingAs($usuarioDocente)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(20)->toDateString(),
            'fecha_fin' => now()->addDays(22)->toDateString(),
            'motivo' => 'Solicitud de docente de materias básicas asignado a Dirección de Área.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::where('docente_id', $docente->id)->latest('id')->firstOrFail();

        // Debe estar directamente pendiente de Director de Área
        $this->assertSame(Constantes::ESTADO_PENDIENTE_AREA, $solicitud->estado);

        // Notificación enviada a Director de Área, NO a Director de Carrera
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $directorArea->id,
            'tipo' => 'pendiente_area',
            'solicitud_id' => $solicitud->id,
        ]);
        $this->assertDatabaseMissing('notificaciones', [
            'usuario_id' => $directorCarrera->id,
            'solicitud_id' => $solicitud->id,
        ]);

        // 2. Director de Carrera NO puede revisarla
        $this->actingAs($directorCarrera)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect()->assertSessionHasErrors();

        // 3. Director de Área la aprueba y pasa a Jefatura
        $this->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->fresh()->estado);

        // 4. Jefatura de Personal emite decisión final
        $this->actingAs($jefatura)->post('/jefatura/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/jefatura/solicitudes/pendientes');

        $this->assertSame(Constantes::ESTADO_APROBADA, $solicitud->fresh()->estado);
    }

    public function test_director_de_area_puede_rechazar_solicitud_de_docente_de_direccion_de_area(): void
    {
        $carreraDireccion = Carrera::where('codigo', 'DAT')->firstOrFail();
        $rolDocente = Rol::where('codigo', Constantes::ROL_DOCENTE)->firstOrFail();

        $usuarioDocente = Usuario::create([
            'codigo' => 'DOC_DAT02',
            'email' => 'docente2.basicas@unsxx.bo',
            'ci' => '99887755',
            'contrasena' => 'password',
            'rol_id' => $rolDocente->id,
            'activo' => true,
        ]);

        $docente = Docente::create([
            'usuario_id' => $usuarioDocente->id,
            'nombres' => 'Docente Dos',
            'apellidos' => 'Materias Básicas',
            'cargo' => 'Docente Materias Básicas',
            'tipo_contrato' => Constantes::CONTRATO_TITULAR,
            'carrera_id' => $carreraDireccion->id,
            'area_id' => $carreraDireccion->area_id,
            'fecha_ingreso' => '2019-02-01',
        ]);

        $directorArea = Usuario::where('codigo', 'DIRA01')->first();

        $this->actingAs($usuarioDocente)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(20)->toDateString(),
            'fecha_fin' => now()->addDays(22)->toDateString(),
            'motivo' => 'Solicitud que será rechazada por el director de área.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::where('docente_id', $docente->id)->latest('id')->firstOrFail();

        $this->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'rechazada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_RECHAZADA, $solicitud->fresh()->estado);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $usuarioDocente->id,
            'tipo' => 'rechazada',
            'solicitud_id' => $solicitud->id,
        ]);
    }
}
