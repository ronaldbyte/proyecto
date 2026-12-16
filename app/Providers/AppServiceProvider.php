<?php

namespace App\Providers;

use App\Models\Solicitud;
use App\Services\ServicioCorreo;
use App\Soporte\Constantes;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (app()->environment('production') || request()->header('X-Forwarded-Proto') === 'https' || str_contains((string) request()->header('host'), 'onrender.com')) {
            URL::forceScheme('https');
        }

        Carbon::setLocale('es');
        Paginator::defaultView('paginacion.simple');

        RateLimiter::for('ingreso', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower($request->ip().'|'.$request->input('codigo', '')));
        });

        try {
            app(ServicioCorreo::class)->aplicarConfiguracion();
        } catch (\Throwable) {
            //
        }

        View::composer(['layouts.principal', 'parciales.menu'], function ($vista) {
            $usuario = auth()->user();
            if (! $usuario) {
                return;
            }

            $cantidadNoLeidas = $usuario->notificacionesNoLeidas()->count();
            $misSolicitudesNoLeidasCount = $usuario->puedeSolicitarLicencia()
                ? $usuario->notificacionesNoLeidas()->whereIn('tipo', ['aprobada', 'rechazada'])->count()
                : 0;
            $pendientesDirectorCount = 0;
            $pendientesJefaturaCount = 0;
            $todasPendientesJefaturaCount = 0;

            if ($usuario->esDirector()) {
                $carreraId = $usuario->docente?->carrera_id;
                $areaId = $usuario->docente?->area_id;

                $consulta = Solicitud::query()->whereHas('docente', function ($q) use ($usuario, $carreraId, $areaId) {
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
                });

                $estados = ($usuario->esDirectorCarrera() || $usuario->esDirectorFps() || $usuario->esDirectorIdiomas())
                    ? [Constantes::ESTADO_PENDIENTE]
                    : [Constantes::ESTADO_PENDIENTE, Constantes::ESTADO_PENDIENTE_AREA];

                $pendientesDirectorCount = $consulta->whereIn('estado', $estados)->count();
            }

            if ($usuario->esJefatura()) {
                $pendientesJefaturaCount = Solicitud::where('estado', Constantes::ESTADO_PENDIENTE_JEFATURA)->count();
                $todasPendientesJefaturaCount = Solicitud::whereIn('estado', [
                    Constantes::ESTADO_PENDIENTE,
                    Constantes::ESTADO_PENDIENTE_AREA,
                    Constantes::ESTADO_PENDIENTE_JEFATURA,
                ])->count();
            }

            $vista->with([
                'cantidadNoLeidas' => $cantidadNoLeidas,
                'misSolicitudesNoLeidasCount' => $misSolicitudesNoLeidasCount,
                'pendientesDirectorCount' => $pendientesDirectorCount,
                'pendientesJefaturaCount' => $pendientesJefaturaCount,
                'todasPendientesJefaturaCount' => $todasPendientesJefaturaCount,
            ]);
        });
    }
}
