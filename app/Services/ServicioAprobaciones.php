<?php

namespace App\Services;

use App\Models\Aprobacion;
use App\Models\Docente;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Soporte\Constantes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ServicioAprobaciones
{
    public function __construct(
        private ServicioVacaciones $vacaciones,
        private ServicioNotificaciones $notificaciones,
        private ServicioAuditoria $auditoria
    ) {}

    public function puedeRevisarComoDirector(Usuario $usuario, Solicitud $solicitud): bool
    {
        if (! $usuario->esDirector() || ! $usuario->activo || ! $usuario->docente) {
            return false;
        }

        if ($solicitud->docente->usuario_id === $usuario->id) {
            return false;
        }

        if ($usuario->esDirectorFps()) {
            return $usuario->docente->carrera_id === $solicitud->docente->carrera_id
                && $solicitud->docente->carrera?->codigo === Constantes::CARRERA_FPS
                && $solicitud->estaPendiente();
        }

        if ($usuario->esDirectorIdiomas()) {
            return $usuario->docente->carrera_id === $solicitud->docente->carrera_id
                && $solicitud->docente->carrera?->codigo === Constantes::CARRERA_IDIOMAS
                && $solicitud->estaPendiente();
        }

        if ($usuario->esDirectorCarrera()) {
            if ($solicitud->docente->carrera?->esCarreraEspecial()) {
                return false;
            }

            if ($solicitud->docente?->esDireccionArea()) {
                return false;
            }

            return $solicitud->estaPendiente()
                && $solicitud->docente->carrera_id === $usuario->docente->carrera_id;
        }

        if ($usuario->esDirectorArea()) {
            if ($solicitud->docente->carrera?->esCarreraEspecial()) {
                return false;
            }

            return ($solicitud->estaPendiente() || $solicitud->estaPendienteArea())
                && $solicitud->docente->area_id === $usuario->docente->area_id;
        }

        return false;
    }

    public function estadoPendienteDe(Usuario $usuario): ?string
    {
        return $this->estadosPendientesDe($usuario)[0] ?? null;
    }

    public function estadosPendientesDe(Usuario $usuario): array
    {
        if ($usuario->esDirectorCarrera() || $usuario->esDirectorFps() || $usuario->esDirectorIdiomas()) {
            return [Constantes::ESTADO_PENDIENTE];
        }

        if ($usuario->esDirectorArea()) {
            return [Constantes::ESTADO_PENDIENTE, Constantes::ESTADO_PENDIENTE_AREA];
        }

        return [];
    }

    public function decidirComoDirector(Solicitud $solicitud, Usuario $usuario, string $decision): void
    {
        if (! $this->puedeRevisarComoDirector($usuario, $solicitud)) {
            throw new InvalidArgumentException('No tiene autorización para revisar esta solicitud.');
        }

        if (! in_array($decision, ['aprobada', 'rechazada'], true)) {
            throw new InvalidArgumentException('La decisión no es válida.');
        }

        DB::transaction(function () use ($solicitud, $usuario, $decision) {
            $solicitud = Solicitud::lockForUpdate()->findOrFail($solicitud->id);

            if (! $this->puedeRevisarComoDirector($usuario, $solicitud)) {
                throw new InvalidArgumentException('La solicitud ya fue atendida.');
            }

            $estadoAnterior = $solicitud->estado;
            $etapa = match (true) {
                $usuario->esDirectorCarrera() => 'director_carrera',
                $usuario->esDirectorFps() => 'director_fps',
                $usuario->esDirectorIdiomas() => 'director_idiomas',
                default => 'director_area',
            };

            $estadoNuevo = $decision === 'rechazada'
                ? Constantes::ESTADO_RECHAZADA
                : Constantes::ESTADO_PENDIENTE_JEFATURA;

            $solicitud->update(['estado' => $estadoNuevo]);

            Aprobacion::create([
                'solicitud_id' => $solicitud->id,
                'usuario_id' => $usuario->id,
                'rol_codigo' => $usuario->codigoRol(),
                'etapa' => $etapa,
                'decision' => $decision,
                'observacion' => null,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $estadoNuevo,
            ]);

            $this->auditoria->registrar(
                'decision_director',
                'solicitud',
                $solicitud->id,
                ['estado' => $estadoAnterior],
                ['estado' => $estadoNuevo, 'decision' => $decision],
                $usuario
            );

            if ($decision === 'rechazada') {
                $this->notificaciones->notificarRechazada($solicitud);
            } else {
                $this->notificaciones->notificarPendienteJefatura($solicitud);
            }
        });
    }

    public function decidirComoJefatura(Solicitud $solicitud, Usuario $usuario, string $decision, string $observacion = ''): void
    {
        if (! $usuario->esJefatura() || $usuario->codigo !== 'JEF001') {
            throw new InvalidArgumentException('Solo la Jefatura de Personal titular (JEF001) tiene atribución para emitir la decisión final.');
        }

        if (! $solicitud->estaPendienteJefatura()) {
            throw new InvalidArgumentException('La solicitud no está pendiente de Jefatura.');
        }

        if (! in_array($decision, ['aprobada', 'rechazada'], true)) {
            throw new InvalidArgumentException('La decisión no es válida.');
        }

        DB::transaction(function () use ($solicitud, $usuario, $decision, $observacion) {
            $solicitud = Solicitud::lockForUpdate()->findOrFail($solicitud->id);

            if (! $solicitud->estaPendienteJefatura()) {
                throw new InvalidArgumentException('La solicitud ya fue atendida.');
            }

            $estadoAnterior = $solicitud->estado;
            $estadoNuevo = $decision === 'aprobada'
                ? Constantes::ESTADO_APROBADA
                : Constantes::ESTADO_RECHAZADA;

            $solicitud->update(['estado' => $estadoNuevo]);

            if ($decision === 'aprobada') {
                $docente = Docente::lockForUpdate()->findOrFail($solicitud->docente_id);
                $this->vacaciones->actualizarDiasUtilizados($docente);
            }

            Aprobacion::create([
                'solicitud_id' => $solicitud->id,
                'usuario_id' => $usuario->id,
                'rol_codigo' => $usuario->codigoRol(),
                'etapa' => 'jefatura',
                'decision' => $decision,
                'observacion' => $observacion ?: null,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $estadoNuevo,
            ]);

            $this->auditoria->registrar(
                'decision_jefatura',
                'solicitud',
                $solicitud->id,
                ['estado' => $estadoAnterior],
                ['estado' => $estadoNuevo, 'decision' => $decision],
                $usuario
            );

            if ($decision === 'aprobada') {
                $this->notificaciones->notificarAprobada($solicitud);
            } else {
                $this->notificaciones->notificarRechazada($solicitud, $observacion);
            }
        });
    }
}
