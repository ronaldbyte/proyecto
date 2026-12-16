<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use App\Models\Solicitud;
use App\Soporte\Constantes;
use Illuminate\Support\Facades\Auth;

class NotificacionController extends Controller
{
    public function listar()
    {
        $usuario = Auth::user();
        $idsNoLeidas = $usuario->notificacionesNoLeidas()->pluck('id')->all();

        if (! empty($idsNoLeidas)) {
            $usuario->notificaciones()
                ->whereIn('id', $idsNoLeidas)
                ->update([
                    'leida' => true,
                    'leida_en' => now(),
                ]);
        }

        $notificaciones = $usuario
            ->notificaciones()
            ->latest()
            ->paginate(15);

        return view('notificaciones.listar', compact('notificaciones', 'idsNoLeidas'));
    }

    public function estado()
    {
        $usuario = Auth::user()->loadMissing('rol', 'docente');
        $cantidad = $usuario->notificacionesNoLeidas()->count();
        $ultima = $usuario->notificacionesNoLeidas()->latest('id')->first();
        $misSolicitudesAviso = $usuario->puedeSolicitarLicencia()
            ? $usuario->notificacionesNoLeidas()->whereIn('tipo', ['aprobada', 'rechazada'])->count()
            : 0;

        $pendientesDirector = 0;
        if ($usuario->esDirector() && $usuario->docente) {
            $carreraId = $usuario->docente->carrera_id;
            $areaId = $usuario->docente->area_id;
            $estados = ($usuario->esDirectorCarrera() || $usuario->esDirectorFps() || $usuario->esDirectorIdiomas())
                ? [Constantes::ESTADO_PENDIENTE]
                : [Constantes::ESTADO_PENDIENTE, Constantes::ESTADO_PENDIENTE_AREA];

            $pendientesDirector = Solicitud::query()
                ->whereHas('docente', function ($q) use ($usuario, $carreraId, $areaId) {
                    $q->where('usuario_id', '!=', $usuario->id);
                    if ($usuario->esDirectorFps()) {
                        $q->where('carrera_id', $carreraId)
                            ->whereHas('carrera', fn ($c) => $c->where('codigo', Constantes::CARRERA_FPS));
                    } elseif ($usuario->esDirectorIdiomas()) {
                        $q->where('carrera_id', $carreraId)
                            ->whereHas('carrera', fn ($c) => $c->where('codigo', Constantes::CARRERA_IDIOMAS));
                    } elseif ($usuario->esDirectorCarrera()) {
                        $q->where('carrera_id', $carreraId);
                        $q->whereHas('carrera', fn ($c) => $c->whereNotIn('codigo', [
                            Constantes::CARRERA_FPS,
                            Constantes::CARRERA_IDIOMAS,
                        ]));
                    } elseif ($usuario->esDirectorArea()) {
                        $q->where('area_id', $areaId);
                        $q->whereHas('carrera', fn ($c) => $c->whereNotIn('codigo', [
                            Constantes::CARRERA_FPS,
                            Constantes::CARRERA_IDIOMAS,
                        ]));
                    }
                })
                ->whereIn('estado', $estados)
                ->count();
        }

        $pendientesJefatura = $usuario->esJefatura()
            ? Solicitud::where('estado', Constantes::ESTADO_PENDIENTE_JEFATURA)->count()
            : 0;

        return response()->json([
            'cantidad' => $cantidad,
            'ultima_id' => $ultima?->id,
            'titulo' => $ultima?->titulo,
            'mis_solicitudes_aviso' => $misSolicitudesAviso,
            'pendientes_director' => $pendientesDirector,
            'pendientes_jefatura' => $pendientesJefatura,
        ]);
    }

    public function marcarLeida(Notificacion $notificacion)
    {
        abort_unless($notificacion->usuario_id === Auth::id(), 403);
        $notificacion->marcarLeida();

        if ($notificacion->solicitud_id) {
            return redirect()->route('solicitudes.ver', $notificacion->solicitud_id);
        }

        return back();
    }

    public function marcarTodas()
    {
        Auth::user()->notificaciones()->where('leida', false)->update([
            'leida' => true,
            'leida_en' => now(),
        ]);

        return back()->with('exito', 'Todas las notificaciones fueron marcadas como leídas.');
    }
}
