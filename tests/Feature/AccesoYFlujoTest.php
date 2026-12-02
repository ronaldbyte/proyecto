<?php

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Soporte\Constantes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccesoYFlujoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_la_portada_redirige_al_ingreso(): void
    {
        $this->get('/')->assertRedirect('/ingresar');
    }

    public function test_la_pantalla_de_ingreso_se_muestra(): void
    {
        $this->get('/ingresar')
            ->assertOk()
            ->assertSee('Gestión de Licencias')
            ->assertSee('Universidad Nacional');
    }

    public function test_un_docente_ingresa_y_ve_su_panel(): void
    {
        $respuesta = $this->post('/ingresar', [
            'codigo' => 'DOC001',
            'contrasena' => 'Unsxx2026',
        ]);

        $respuesta->assertRedirect('/panel');
        $this->get('/panel')
            ->assertOk()
            ->assertSee('Pedro Condori López')
            ->assertSee('Solicitar licencia')
            ->assertDontSee('← Volver');
    }

    public function test_un_docente_no_entra_a_jefatura(): void
    {
        $this->post('/ingresar', [
            'codigo' => 'DOC001',
            'contrasena' => 'Unsxx2026',
        ]);

        $this->get('/jefatura/docentes')->assertForbidden();
    }

    public function test_el_director_ve_solicitudes_pendientes(): void
    {
        $this->post('/ingresar', [
            'codigo' => 'DIRC01',
            'contrasena' => 'Unsxx2026',
        ]);

        $this->get('/panel')->assertOk()->assertSee('Panel de dirección');
        $this->get('/direccion/pendientes')->assertOk()->assertSee('← Volver');
    }

    public function test_jefatura_ve_el_panel_administrativo(): void
    {
        $this->post('/ingresar', [
            'codigo' => 'JEF001',
            'contrasena' => 'Unsxx2026',
        ]);

        $this->get('/panel')
            ->assertOk()
            ->assertSee('Jefatura de Personal')
            ->assertSee('Docentes con días excedidos')
            ->assertDontSee('Solicitar mi licencia')
            ->assertDontSee('MI LICENCIA');

        $this->get('/jefatura/docentes/crear')
            ->assertOk()
            ->assertSee('Vigencia del contrato')
            ->assertSee('← Volver')
            ->assertSee('Área Salud')
            ->assertSee('Bioquímica Farmacia')
            ->assertSee('Agronomía')
            ->assertSee('Contaduría Pública')
            ->assertDontSee('name="dias_utilizados"', false)
            ->assertSee('Código de ingreso')
            ->assertSee('name="codigo"', false);

        $this->get('/notificaciones')
            ->assertOk()
            ->assertSee('Notificaciones');

        $this->get('/notificaciones/estado')
            ->assertOk()
            ->assertJsonStructure(['cantidad']);

        $this->get('/jefatura/avisos')
            ->assertOk()
            ->assertSee('Gmail del sistema')
            ->assertSee('Activar avisos al celular')
            ->assertDontSee('Gmail de Jefatura');

        $this->get('/jefatura/personal')
            ->assertOk()
            ->assertSee('María Elena')
            ->assertSee('jefatura@unsxx.bo');

        $this->get('/jefatura/personal/crear')->assertOk()->assertSee('Registrar jefe de personal');
    }

    public function test_codigo_incorrecto_no_ingresa(): void
    {
        $this->from('/ingresar')->post('/ingresar', [
            'codigo' => 'XXX',
            'contrasena' => 'mala',
        ])->assertRedirect('/ingresar');
    }

    public function test_un_docente_puede_consultar_su_codigo_por_ci(): void
    {
        $usuario = Usuario::where('codigo', 'DOC001')->firstOrFail();
        $usuario->update(['ci' => '1234567']);

        $respuesta = $this->postJson('/consultar-codigo', ['ci' => '1234567']);
        $respuesta->assertOk()
            ->assertJson([
                'exito' => true,
            ])
            ->assertJsonFragment(['codigo' => 'DOC001']);
    }

    public function test_consulta_codigo_con_ci_inexistente_retorna_404(): void
    {
        $respuesta = $this->postJson('/consultar-codigo', ['ci' => '99999999']);
        $respuesta->assertNotFound()
            ->assertJson(['exito' => false]);
    }

    public function test_jefatura_puede_registrar_docente_sin_correo_ni_celular_y_docente_los_completa_al_ingresar(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();
        $carrera = Carrera::where('codigo', 'INF')->firstOrFail();
        $rolDocente = Rol::where('codigo', Constantes::ROL_DOCENTE)->firstOrFail();

        // 1. Jefatura registra al docente dejando correo y teléfono vacíos
        $this->actingAs($jefatura)->post('/jefatura/docentes', [
            'ci' => '87654321',
            'nombres' => 'Luis Fernando',
            'apellidos' => 'Paredes Quispe',
            'email' => '',
            'telefono' => '',
            'cargo' => 'Docente Titular',
            'tipo_contrato' => Constantes::CONTRATO_TITULAR,
            'carrera_id' => $carrera->id,
            'rol_id' => $rolDocente->id,
            'fecha_ingreso' => '2020-03-01',
        ])->assertRedirect('/jefatura/docentes');

        $usuarioNuevo = Usuario::where('ci', '87654321')->firstOrFail();
        $this->assertNull($usuarioNuevo->email);
        $this->assertNull($usuarioNuevo->docente->telefono);
        $this->assertTrue($usuarioNuevo->debe_cambiar_contrasena);

        // 2. El docente (como invitado) consulta su código con su CI
        $this->post('/salir');
        $consulta = $this->postJson('/consultar-codigo', ['ci' => '87654321']);
        $consulta->assertOk()->assertJsonFragment(['codigo' => $usuarioNuevo->codigo]);

        // 3. El docente ingresa con su código y CI, y el sistema lo obliga a cambiar contraseña y completar correo/celular
        $this->post('/ingresar', [
            'codigo' => $usuarioNuevo->codigo,
            'contrasena' => '87654321',
        ])->assertRedirect('/panel');

        $this->get('/panel')->assertRedirect('/contrasena');

        $this->get('/contrasena')
            ->assertOk()
            ->assertSee('Correo electrónico')
            ->assertSee('Número de celular');

        // 4. Si intenta guardar sin correo ni celular, debe exigirlos
        $this->post('/contrasena', [
            'contrasena_actual' => '87654321',
            'contrasena' => 'NuevaClave2026',
            'contrasena_confirmation' => 'NuevaClave2026',
        ])->assertSessionHasErrors(['email', 'telefono']);

        // 5. Al completar ambos campos y su nueva contraseña, se guardan y aparecen en Jefatura
        $this->post('/contrasena', [
            'email' => 'luis.paredes@gmail.com',
            'telefono' => '72345678',
            'contrasena_actual' => '87654321',
            'contrasena' => 'NuevaClave2026',
            'contrasena_confirmation' => 'NuevaClave2026',
        ])->assertRedirect('/panel');

        $usuarioNuevo->refresh();
        $this->assertSame('luis.paredes@gmail.com', $usuarioNuevo->email);
        $this->assertSame('72345678', $usuarioNuevo->docente->telefono);
        $this->assertFalse($usuarioNuevo->debe_cambiar_contrasena);

        // 6. Jefatura ya ve rescatados automáticamente el correo y el celular en la ficha del docente
        $this->actingAs($jefatura)
            ->get('/jefatura/docentes/'.$usuarioNuevo->docente->id)
            ->assertOk()
            ->assertSee('luis.paredes@gmail.com')
            ->assertSee('72345678');
    }

    public function test_estado_de_notificaciones_incluye_contadores_en_vivo(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();

        $this->actingAs($jefatura)
            ->getJson('/notificaciones/estado')
            ->assertOk()
            ->assertJsonStructure(['cantidad', 'pendientes_director', 'pendientes_jefatura']);
    }

    public function test_el_codigo_de_ingreso_acepta_minusculas_y_espacios(): void
    {
        $this->post('/ingresar', [
            'codigo' => ' doc001 ',
            'contrasena' => 'Unsxx2026',
        ])->assertRedirect('/panel');
    }

    public function test_notificaciones_se_marcan_leidas_automaticamente_al_ingresar_y_sin_botones_extra(): void
    {
        $docenteUsuario = Usuario::where('codigo', 'DOC001')->firstOrFail();

        Notificacion::create([
            'usuario_id' => $docenteUsuario->id,
            'tipo' => 'aprobada',
            'titulo' => 'Solicitud aprobada',
            'mensaje' => 'Su solicitud fue aprobada.',
            'leida' => false,
        ]);

        // Antes de abrir notificaciones, aparecen en vivo tanto en Notificaciones como en Mis solicitudes
        $this->actingAs($docenteUsuario)
            ->getJson('/notificaciones/estado')
            ->assertOk()
            ->assertJson([
                'cantidad' => 1,
                'mis_solicitudes_aviso' => 1,
            ]);

        // Al entrar a Notificaciones se marcan leídas automáticamente y no aparecen botones de "Marcar como leída"
        $respuesta = $this->actingAs($docenteUsuario)->get('/notificaciones');
        $respuesta->assertOk()
            ->assertSee('Solicitud aprobada')
            ->assertDontSee('Marcar como leída')
            ->assertDontSee('Marcar todas como leídas');

        $this->assertSame(0, $docenteUsuario->notificacionesNoLeidas()->count());
    }

    public function test_paneles_muestran_correo_y_celular_y_formulario_docente_sin_texto_extra(): void
    {
        $jefatura = Usuario::where('codigo', 'JEF001')->firstOrFail();
        $director = Usuario::where('codigo', 'DIRA01')->firstOrFail();
        $docente = Usuario::where('codigo', 'DOC001')->firstOrFail();

        $this->actingAs($docente)->get('/panel')
            ->assertOk()
            ->assertSee($docente->email)
            ->assertSee($docente->docente->telefono);

        $this->actingAs($director)->get('/panel')
            ->assertOk()
            ->assertSee($director->email)
            ->assertSee($director->docente->telefono);

        $this->actingAs($jefatura)->get('/panel')
            ->assertOk()
            ->assertSee($jefatura->email)
            ->assertSee($jefatura->docente->telefono);

        $this->actingAs($jefatura)->get('/jefatura/docentes/crear')
            ->assertOk()
            ->assertDontSee('El docente podrá completarlo al ingresar');
    }
}
