<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarDocenteRequest;
use App\Models\Aprobacion;
use App\Models\Auditoria;
use App\Models\Area;
use App\Models\Carrera;
use App\Models\Docente;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\ServicioAuditoria;
use App\Services\ServicioVacaciones;
use App\Soporte\Constantes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

class DocenteGestionController extends Controller
{
    public function __construct(
        private ServicioVacaciones $vacaciones,
        private ServicioAuditoria $auditoria
    ) {}

    public function listar(Request $request)
    {
        $consulta = Docente::with(['usuario.rol', 'carrera', 'area']);

        if ($busqueda = trim((string) $request->get('buscar'))) {
            $consulta->where(function ($q) use ($busqueda) {
                $q->where('nombre_completo', 'like', "%{$busqueda}%")
                    ->orWhere('nombres', 'like', "%{$busqueda}%")
                    ->orWhere('apellidos', 'like', "%{$busqueda}%")
                    ->orWhereHas('usuario', fn ($u) => $u
                        ->where('codigo', 'like', "%{$busqueda}%")
                        ->orWhere('ci', 'like', "%{$busqueda}%"));
            });
        }

        if ($request->filled('carrera_id')) {
            $consulta->where('carrera_id', $request->carrera_id);
        }

        if ($request->filled('area_id')) {
            $consulta->where('area_id', $request->area_id);
        }

        if ($request->filled('rol_id')) {
            $consulta->whereHas('usuario', fn ($u) => $u->where('rol_id', $request->rol_id));
        }

        if ($request->filled('tipo_contrato')) {
            $consulta->where('tipo_contrato', $request->tipo_contrato);
        }

        if ($request->get('excedidos') === '1') {
            $consulta->whereColumn('dias_utilizados', '>', 'dias_asignados');
        }

        $docentes = $consulta
            ->whereHas('usuario.rol', fn ($q) => $q->where('codigo', '!=', Constantes::ROL_JEFATURA))
            ->orderBy('apellidos')->paginate(12)->withQueryString();
        $carreras = Carrera::with('area')->orderBy('nombre')->get();
        $areas = Area::with(['carreras' => fn ($q) => $q->orderBy('nombre')])->orderBy('nombre')->get();
        $roles = Rol::where('codigo', '!=', Constantes::ROL_JEFATURA)->orderBy('nombre')->get();
        $tiposContrato = Constantes::tiposContrato();

        return view('jefatura.docentes.listar', compact('docentes', 'carreras', 'areas', 'roles', 'tiposContrato'));
    }

    public function controlBoletas(Request $request): View
    {
        $gestionPorDefecto = ((int) now()->format('Y') - 1).'-'.now()->format('Y');
        $validated = $request->validate([
            'gestion' => ['nullable', 'string', 'max:50'],
        ]);
        $gestion = trim((string) ($validated['gestion'] ?? $gestionPorDefecto));
        if ($gestion === '') {
            $gestion = $gestionPorDefecto;
        }

        $docentes = Docente::query()
            ->with(['usuario', 'carrera'])
            ->whereIn('tipo_contrato', [
                Constantes::CONTRATO_TITULAR,
                Constantes::CONTRATO_CONTRATADO,
                Constantes::CONTRATO_INTERINO,
            ])
            ->whereHas('usuario.rol', fn ($query) => $query->where('codigo', '!=', Constantes::ROL_JEFATURA))
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->get();

        $registros = Auditoria::query()
            ->with('usuario')
            ->where('accion', 'registrar_entrega_boleta')
            ->where('entidad', 'boleta')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Auditoria $registro): bool => ($registro->datos_nuevos['gestion'] ?? null) === $gestion)
            ->unique('entidad_id')
            ->keyBy('entidad_id');

        $docentes->each(function (Docente $docente) use ($registros): void {
            $registro = $registros->get($docente->id);
            $docente->setAttribute('boleta_entregada', $registro !== null);
            $docente->setAttribute('boleta_entregada_en', $registro?->created_at);
            $docente->setAttribute('boleta_entregada_por', $registro?->usuario?->codigo);
        });

        $total = $docentes->count();
        $entregadas = $docentes->where('boleta_entregada', true)->count();
        $pendientes = $total - $entregadas;

        return view('jefatura.boletas.index', compact('docentes', 'gestion', 'total', 'entregadas', 'pendientes'));
    }

    public function registrarImpresionBoleta(Request $request, Docente $docente): JsonResponse
    {
        $validated = $request->validate([
            'gestion' => ['required', 'string', 'max:50'],
        ]);

        abort_unless($docente->gozaVacaciones(), 422);

        $this->guardarEntregaBoletaEnAuditoria($docente, trim($validated['gestion']), 'impresion');

        return response()->json(['ok' => true]);
    }

    public function registrarEntregaBoleta(Request $request, Docente $docente): RedirectResponse
    {
        $validated = $request->validate([
            'gestion' => ['required', 'string', 'max:50'],
        ]);

        abort_unless($docente->gozaVacaciones(), 422);

        $gestion = trim($validated['gestion']);
        $this->guardarEntregaBoletaEnAuditoria($docente, $gestion, 'registro_manual');

        return redirect()->route('jefatura.boletas', ['gestion' => $gestion])
            ->with('exito', 'La boleta quedó registrada como entregada.');
    }

    private function guardarEntregaBoletaEnAuditoria(Docente $docente, string $gestion, string $origen): void
    {
        $this->auditoria->registrar(
            'registrar_entrega_boleta',
            'boleta',
            $docente->id,
            null,
            ['gestion' => $gestion, 'origen' => $origen]
        );
    }
    public function crear()
    {
        $codigoGenerado = '';
        if (old('rol_id') && ($rol = Rol::find(old('rol_id')))) {
            $codigoGenerado = $this->codigoEnSesion('codigo_nuevo_docente', $rol->codigo);
        }

        return view('jefatura.docentes.formulario', [
            'docente' => null,
            'codigoGenerado' => $codigoGenerado,
            'carreras' => Carrera::with('area')->orderBy('nombre')->get(),
            'areas' => Area::with(['carreras' => fn ($q) => $q->orderBy('nombre')])->orderBy('nombre')->get(),
            'roles' => Rol::where('codigo', '!=', Constantes::ROL_JEFATURA)->orderBy('nombre')->get(),
            'tiposContrato' => Constantes::tiposContrato(),
        ]);
    }

    public function sugerirCodigo(Request $request)
    {
        if (! $request->filled('rol_id')) {
            return response()->json(['codigo' => '']);
        }

        $rol = Rol::find($request->rol_id);
        $codigo = Usuario::generarCodigoUnico($rol?->codigo);
        session(['codigo_nuevo_docente' => $codigo]);

        return response()->json([
            'codigo' => $codigo,
        ]);
    }

    public function guardar(GuardarDocenteRequest $request)
    {
        $carrera = Carrera::findOrFail($request->carrera_id);
        $rol = Rol::findOrFail($request->rol_id);
        abort_if($rol->codigo === Constantes::ROL_JEFATURA, 403);

        $codigo = $this->codigoDesdeSesion('codigo_nuevo_docente', $rol->codigo);

        DB::transaction(function () use ($request, $carrera, $codigo) {
            $usuario = Usuario::create([
                'ci' => $request->ci,
                'codigo' => $codigo,
                'email' => $request->filled('email') ? trim((string) $request->email) : null,
                'contrasena' => $request->ci, // Usar CI como contraseña por defecto
                'rol_id' => $request->rol_id,
                'activo' => true,
                'debe_cambiar_contrasena' => true,
            ]);

            $docente = Docente::create([
                'usuario_id' => $usuario->id,
                'nombres' => $request->nombres,
                'apellidos' => $request->apellidos,
                'telefono' => $request->filled('telefono') ? trim((string) $request->telefono) : null,
                'cargo' => $request->cargo,
                'tipo_contrato' => $request->tipo_contrato,
                'carrera_id' => $carrera->id,
                'area_id' => $carrera->area_id,
                'fecha_ingreso' => $request->fecha_ingreso,
                'dias_utilizados' => 0,
            ]);

            $this->auditoria->registrar('crear_docente', 'docente', $docente->id, null, $docente->toArray());
        });

        session()->forget('codigo_nuevo_docente');

        return redirect()->route('jefatura.docentes.listar')->with('exito', 'Docente registrado. Código de ingreso: '.$codigo);
    }

    public function editar(Docente $docente)
    {
        $this->asegurarNoEsJefatura($docente);
        $docente->load('usuario');

        return view('jefatura.docentes.formulario', [
            'docente' => $docente,
            'carreras' => Carrera::with('area')->orderBy('nombre')->get(),
            'areas' => Area::with(['carreras' => fn ($q) => $q->orderBy('nombre')])->orderBy('nombre')->get(),
            'roles' => Rol::where('codigo', '!=', Constantes::ROL_JEFATURA)->orderBy('nombre')->get(),
            'tiposContrato' => Constantes::tiposContrato(),
        ]);
    }

    public function actualizar(GuardarDocenteRequest $request, Docente $docente)
    {
        $this->asegurarNoEsJefatura($docente);
        $carrera = Carrera::findOrFail($request->carrera_id);
        $rol = Rol::findOrFail($request->rol_id);
        abort_if($rol->codigo === Constantes::ROL_JEFATURA, 403);
        $anterior = $docente->toArray();

        DB::transaction(function () use ($request, $docente, $carrera) {
            $datosUsuario = [
                'ci' => $request->ci,
                'email' => $request->filled('email') ? trim((string) $request->email) : null,
                'rol_id' => $request->rol_id,
                'activo' => $request->boolean('activo'),
            ];

            if ($request->filled('contrasena')) {
                $datosUsuario['contrasena'] = $request->contrasena;
                $datosUsuario['debe_cambiar_contrasena'] = true;
            }

            $docente->usuario->update($datosUsuario);

            $docente->update([
                'nombres' => $request->nombres,
                'apellidos' => $request->apellidos,
                'telefono' => $request->filled('telefono') ? trim((string) $request->telefono) : null,
                'cargo' => $request->cargo,
                'tipo_contrato' => $request->tipo_contrato,
                'carrera_id' => $carrera->id,
                'area_id' => $carrera->area_id,
                'fecha_ingreso' => $request->fecha_ingreso,
            ]);

            $this->vacaciones->actualizarDiasUtilizados($docente->fresh());
        });

        $this->auditoria->registrar('actualizar_docente', 'docente', $docente->id, $anterior, $docente->fresh()->toArray());

        return redirect()->route('jefatura.docentes.listar')->with('exito', 'Docente actualizado correctamente.');
    }

    public function desactivar(Docente $docente)
    {
        $this->asegurarNoEsJefatura($docente);
        $docente->usuario->update(['activo' => ! $docente->usuario->activo]);
        $estado = $docente->usuario->activo ? 'activado' : 'desactivado';

        $this->auditoria->registrar('cambiar_estado_docente', 'docente', $docente->id, null, ['activo' => $docente->usuario->activo]);

        return back()->with('exito', "El docente fue {$estado} correctamente.");
    }

    public function guardarConfiguracionBoleta(Request $request, Docente $docente)
    {
        $this->asegurarNoEsJefatura($docente);

        $validated = $request->validate([
            'gestion' => ['nullable', 'string', 'max:50'],
            'fecha_inicio' => ['nullable', 'string', 'max:20'],
            'acumulados' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'licencias_pasadas' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'descanso' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'receso' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'es_restauracion' => ['nullable', 'boolean'],
        ]);

        $esRestauracion = (bool) ($validated['es_restauracion'] ?? false);
        $previa = is_array($docente->configuracion_boleta) ? $docente->configuracion_boleta : [];
        $valoresPrevios = [
            'gestion' => (string) ($previa['gestion'] ?? ''),
            'fecha_inicio' => (string) ($previa['fecha_inicio'] ?? ''),
            'acumulados' => (float) ($previa['acumulados'] ?? 0),
            'licencias_pasadas' => (float) ($previa['licencias_pasadas'] ?? 0),
            'descanso' => (float) ($previa['descanso'] ?? 5),
            'receso' => (float) ($previa['receso'] ?? 3),
        ];

        $historial = is_array($previa['historial'] ?? null) ? array_values($previa['historial']) : [];
        if (empty($historial) && ! empty($previa['anterior']) && is_array($previa['anterior'])) {
            $historial = [$previa['anterior']];
        }

        $configActual = [
            'gestion' => (string) ($validated['gestion'] ?? ''),
            'fecha_inicio' => (string) ($validated['fecha_inicio'] ?? ''),
            'acumulados' => (float) ($validated['acumulados'] ?? 0),
            'licencias_pasadas' => (float) ($validated['licencias_pasadas'] ?? 0),
            'descanso' => (float) ($validated['descanso'] ?? 5),
            'receso' => (float) ($validated['receso'] ?? 3),
            'actualizado_en' => now()->toDateTimeString(),
        ];

        $cambioValores = ! empty($previa) && (
            $valoresPrevios['gestion'] !== $configActual['gestion']
            || $valoresPrevios['fecha_inicio'] !== $configActual['fecha_inicio']
            || $valoresPrevios['acumulados'] !== $configActual['acumulados']
            || $valoresPrevios['licencias_pasadas'] !== $configActual['licencias_pasadas']
            || $valoresPrevios['descanso'] !== $configActual['descanso']
            || $valoresPrevios['receso'] !== $configActual['receso']
        );

        if ($cambioValores && ! $esRestauracion) {
            $primero = $historial[0] ?? null;
            $esIgualAlPrimero = is_array($primero)
                && (string) ($primero['gestion'] ?? '') === $valoresPrevios['gestion']
                && (string) ($primero['fecha_inicio'] ?? '') === $valoresPrevios['fecha_inicio']
                && (float) ($primero['acumulados'] ?? 0) === $valoresPrevios['acumulados']
                && (float) ($primero['licencias_pasadas'] ?? 0) === $valoresPrevios['licencias_pasadas']
                && (float) ($primero['descanso'] ?? 5) === $valoresPrevios['descanso']
                && (float) ($primero['receso'] ?? 3) === $valoresPrevios['receso'];

            if (! $esIgualAlPrimero) {
                array_unshift($historial, $valoresPrevios);
                $historial = array_slice($historial, 0, 5);
            }
        }

        if (! empty($historial)) {
            $configActual['anterior'] = $historial[0];
            $configActual['historial'] = $historial;
        }

        $docente->update([
            'configuracion_boleta' => $configActual,
        ]);

        return response()->json([
            'ok' => true,
            'mensaje' => 'Valores de boleta guardados correctamente.',
            'configuracion' => $configActual,
        ]);
    }

    public function ver(Docente $docente)
    {
        $this->asegurarNoEsJefatura($docente);
        $docente->load(['usuario.rol', 'carrera', 'area']);
        $solicitudes = $docente->solicitudes()->with('aprobaciones.usuario')->latest()->get();

        return view('jefatura.docentes.ver', compact('docente', 'solicitudes'));
    }

    public function eliminar(Docente $docente)
    {
        $this->asegurarNoEsJefatura($docente);
        $nombre = $docente->nombre_completo;
        $codigo = $docente->usuario?->codigo;

        DB::transaction(function () use ($docente) {
            $usuario = $docente->usuario;
            $solicitudesIds = $docente->solicitudes()->pluck('id');

            // 1. Limpiar aprobaciones y notificaciones de las solicitudes de este docente
            Aprobacion::whereIn('solicitud_id', $solicitudesIds)->delete();
            Notificacion::whereIn('solicitud_id', $solicitudesIds)->delete();

            // 2. Si este usuario aprobó solicitudes de otros docentes (ej. director)
            if ($usuario) {
                Aprobacion::where('usuario_id', $usuario->id)->delete();
                Notificacion::where('usuario_id', $usuario->id)->delete();
            }

            // 3. Eliminar solicitudes de este docente
            $docente->solicitudes()->delete();

            // 4. Auditoría
            $this->auditoria->registrar('eliminar_docente', 'docente', $docente->id, $docente->toArray(), null);

            // 5. Eliminar perfil docente y cuenta de usuario
            $docente->delete();

            if ($usuario) {
                $usuario->delete();
            }
        });

        return redirect()->route('jefatura.docentes.listar')
            ->with('exito', "El docente {$nombre} ({$codigo}) fue eliminado permanentemente de la base de datos.");
    }

    private function asegurarNoEsJefatura(Docente $docente): void
    {
        abort_if($docente->usuario?->esJefatura(), 404);
    }

    private function codigoEnSesion(string $clave, string $rolCodigo): string
    {
        $actual = (string) session($clave, '');

        $prefijoEsperado = match ($rolCodigo) {
            Constantes::ROL_DIRECTOR_CARRERA => 'DIRC',
            Constantes::ROL_DIRECTOR_AREA => 'DIRA',
            Constantes::ROL_DIRECTOR_FPS => 'DIRF',
            Constantes::ROL_DIRECTOR_IDIOMAS => 'DIRI',
            Constantes::ROL_JEFATURA => 'JEF',
            default => 'DOC',
        };

        if ($actual !== ''
            && str_starts_with($actual, $prefijoEsperado)
            && ! Usuario::where('codigo', $actual)->exists()) {
            return $actual;
        }

        $codigo = Usuario::generarCodigoUnico($rolCodigo);
        session([$clave => $codigo]);

        return $codigo;
    }

    private function codigoDesdeSesion(string $clave, string $rolCodigo): string
    {
        $codigo = (string) session($clave, '');

        $prefijoEsperado = match ($rolCodigo) {
            Constantes::ROL_DIRECTOR_CARRERA => 'DIRC',
            Constantes::ROL_DIRECTOR_AREA => 'DIRA',
            Constantes::ROL_DIRECTOR_FPS => 'DIRF',
            Constantes::ROL_DIRECTOR_IDIOMAS => 'DIRI',
            Constantes::ROL_JEFATURA => 'JEF',
            default => 'DOC',
        };

        if ($codigo !== '' && str_starts_with($codigo, $prefijoEsperado) && ! Usuario::where('codigo', $codigo)->exists()) {
            return $codigo;
        }

        return Usuario::generarCodigoUnico($rolCodigo);
    }
}
