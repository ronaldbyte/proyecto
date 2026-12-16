<?php

namespace Tests\Feature;

use App\Models\Aprobacion;
use App\Models\Carrera;
use App\Models\Docente;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Soporte\Constantes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FlujoEspecialFpsIdiomasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_jefatura_ve_las_nuevas_carreras_y_roles_al_registrar_personal(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();

        $this->actingAs($jefatura)->get('/jefatura/docentes/crear')
            ->assertOk()
            ->assertSee('Dirección de Formación Político Sindical')
            ->assertSee('Idiomas')
            ->assertSee('Director FPS')
            ->assertSee('Director de Idiomas');
    }

    public function test_docente_fps_pasa_por_su_director_y_luego_por_jefatura(): void
    {
        Mail::fake();
        $docente = $this->crearUsuarioDocente('DOCFPS01', Constantes::ROL_DOCENTE, Constantes::CARRERA_FPS);
        $director = $this->crearUsuarioDocente('DIRFPS01', Constantes::ROL_DIRECTOR_FPS, Constantes::CARRERA_FPS);
        $directorArea = $this->crearUsuarioDocente('DIRSOC01', Constantes::ROL_DIRECTOR_AREA, Constantes::CARRERA_FPS);
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();

        $this->actingAs($docente)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(20)->toDateString(),
            'fecha_fin' => now()->addDays(22)->toDateString(),
            'motivo' => 'Solicitud de licencia para actividades institucionales.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::where('docente_id', $docente->docente->id)->firstOrFail();
        $this->assertSame(Constantes::ESTADO_PENDIENTE, $solicitud->estado);
        $this->assertSame(3.0, (float) $solicitud->dias_solicitados);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $director->id,
            'tipo' => 'pendiente_fps',
            'solicitud_id' => $solicitud->id,
        ]);
        $this->assertDatabaseMissing('notificaciones', [
            'usuario_id' => $directorArea->id,
            'solicitud_id' => $solicitud->id,
        ]);

        $this->actingAs($director)->getJson('/notificaciones/estado')
            ->assertOk()
            ->assertJsonPath('pendientes_director', 1);

        $this->actingAs($directorArea)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect()->assertSessionHasErrors();

        $this->assertSame(Constantes::ESTADO_PENDIENTE, $solicitud->fresh()->estado);

        $this->actingAs($director)->get('/direccion/pendientes')
            ->assertOk()
            ->assertSee($solicitud->docente->nombre_completo);

        $this->actingAs($director)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->fresh()->estado);
        $this->assertDatabaseHas('aprobaciones', [
            'solicitud_id' => $solicitud->id,
            'usuario_id' => $director->id,
            'etapa' => 'director_fps',
        ]);

        $this->actingAs($jefatura)->post('/jefatura/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/jefatura/solicitudes/pendientes');

        $this->assertSame(Constantes::ESTADO_APROBADA, $solicitud->fresh()->estado);
        $this->assertSame(3.0, (float) $docente->docente->fresh()->dias_utilizados);
    }

    public function test_docente_idiomas_pasa_por_su_director_y_luego_por_jefatura(): void
    {
        Mail::fake();
        $docente = $this->crearUsuarioDocente('DOCIDI01', Constantes::ROL_DOCENTE, Constantes::CARRERA_IDIOMAS);
        $director = $this->crearUsuarioDocente('DIRIDI01', Constantes::ROL_DIRECTOR_IDIOMAS, Constantes::CARRERA_IDIOMAS);

        $this->actingAs($docente)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(25)->toDateString(),
            'fecha_fin' => now()->addDays(26)->toDateString(),
            'motivo' => 'Solicitud de licencia para actividades institucionales.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::where('docente_id', $docente->docente->id)->firstOrFail();
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $director->id,
            'tipo' => 'pendiente_idiomas',
            'solicitud_id' => $solicitud->id,
        ]);

        $this->actingAs($director)->post('/direccion/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/direccion/pendientes');

        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->fresh()->estado);
        $this->assertDatabaseHas('aprobaciones', [
            'solicitud_id' => $solicitud->id,
            'usuario_id' => $director->id,
            'etapa' => 'director_idiomas',
        ]);
    }

    public function test_solicitud_del_director_fps_va_directamente_a_jefatura(): void
    {
        Mail::fake();
        $director = $this->crearUsuarioDocente('DIRFPS02', Constantes::ROL_DIRECTOR_FPS, Constantes::CARRERA_FPS);
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();

        $this->actingAs($director)->post('/solicitudes', [
            'fecha_inicio' => now()->addDays(30)->toDateString(),
            'fecha_fin' => now()->addDays(30)->toDateString(),
            'motivo' => 'Solicitud personal de licencia por asunto institucional.',
        ])->assertRedirect('/solicitudes');

        $solicitud = Solicitud::where('docente_id', $director->docente->id)->firstOrFail();
        $this->assertSame(Constantes::ESTADO_PENDIENTE_JEFATURA, $solicitud->estado);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $jefatura->id,
            'tipo' => 'pendiente_jefatura',
            'solicitud_id' => $solicitud->id,
        ]);
        $this->assertSame(0, Aprobacion::where('solicitud_id', $solicitud->id)->count());

        $this->actingAs($jefatura)->post('/jefatura/solicitudes/'.$solicitud->id.'/decidir', [
            'decision' => 'aprobada',
        ])->assertRedirect('/jefatura/solicitudes/pendientes');

        $this->assertSame(Constantes::ESTADO_APROBADA, $solicitud->fresh()->estado);
    }

    public function test_jefatura_no_puede_asignar_un_rol_director_especial_a_otra_carrera(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();
        $carreraComun = Carrera::where('codigo', 'INF')->firstOrFail();
        $rolDirectorFps = Rol::where('codigo', Constantes::ROL_DIRECTOR_FPS)->firstOrFail();

        $this->actingAs($jefatura)->from('/jefatura/docentes/crear')->post('/jefatura/docentes', [
            'ci' => '98765432',
            'nombres' => 'Director',
            'apellidos' => 'Incompatible',
            'email' => '',
            'telefono' => '',
            'cargo' => 'Director FPS',
            'tipo_contrato' => Constantes::CONTRATO_TITULAR,
            'carrera_id' => $carreraComun->id,
            'rol_id' => $rolDirectorFps->id,
            'fecha_ingreso' => '2020-03-01',
        ])->assertRedirect('/jefatura/docentes/crear')->assertSessionHasErrors('carrera_id');

        $this->assertDatabaseMissing('usuarios', ['ci' => '98765432']);
    }

    private function crearUsuarioDocente(string $codigo, string $rolCodigo, string $carreraCodigo): Usuario
    {
        $rol = Rol::where('codigo', $rolCodigo)->firstOrFail();
        $carrera = Carrera::where('codigo', $carreraCodigo)->firstOrFail();
        $numero = (string) (90000000 + Usuario::count() + 1);

        $usuario = Usuario::create([
            'ci' => $numero,
            'codigo' => $codigo,
            'email' => strtolower($codigo).'@example.test',
            'contrasena' => 'Password123',
            'rol_id' => $rol->id,
            'activo' => true,
        ]);

        Docente::create([
            'usuario_id' => $usuario->id,
            'nombres' => 'Usuario',
            'apellidos' => $codigo,
            'telefono' => '70000000',
            'cargo' => $rol->nombre,
            'tipo_contrato' => Constantes::CONTRATO_TITULAR,
            'carrera_id' => $carrera->id,
            'area_id' => $carrera->area_id,
            'fecha_ingreso' => '2018-01-01',
        ]);

        return $usuario->fresh(['rol', 'docente.carrera']);
    }
}
