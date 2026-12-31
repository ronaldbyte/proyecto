<?php

namespace App\Models;

use App\Services\ServicioVacaciones;
use App\Soporte\Constantes;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Docente extends Model
{
    protected $table = 'docentes';

    protected $fillable = [
        'usuario_id',
        'nombres',
        'apellidos',
        'nombre_completo',
        'telefono',
        'cargo',
        'tipo_contrato',
        'carrera_id',
        'area_id',
        'fecha_ingreso',
        'antiguedad_anios',
        'dias_asignados',
        'dias_utilizados',
        'configuracion_boleta',
    ];

    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'date',
            'antiguedad_anios' => 'integer',
            'dias_asignados' => 'integer',
            'dias_utilizados' => 'float',
            'configuracion_boleta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Docente $docente) {
            $docente->nombre_completo = trim($docente->nombres.' '.$docente->apellidos);
            $vacaciones = app(ServicioVacaciones::class);
            if ($docente->fecha_ingreso) {
                $docente->antiguedad_anios = $vacaciones->calcularAntiguedad($docente->fecha_ingreso->toDateString());
            }

            $antiguedadParaAsignacion = $docente->fecha_ingreso
                ? $vacaciones->calcularAntiguedadAlInicioDeGestion($docente->fecha_ingreso->toDateString())
                : (int) $docente->antiguedad_anios;

            $docente->dias_asignados = $vacaciones->diasAsignadosSegunAntiguedad(
                $docente->tipo_contrato ?: Constantes::CONTRATO_TITULAR,
                $antiguedadParaAsignacion
            );

            if (! $docente->exists) {
                $docente->dias_utilizados = 0;
            }
        });
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function carrera(): BelongsTo
    {
        return $this->belongsTo(Carrera::class, 'carrera_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'docente_id');
    }

    public function esDireccionArea(): bool
    {
        return $this->carrera?->esDireccionArea() ?? false;
    }

    public function gozaVacaciones(): bool
    {
        return Constantes::gozaVacaciones($this->tipo_contrato);
    }

    public function etiquetaContrato(): string
    {
        return Constantes::etiquetaContrato($this->tipo_contrato);
    }

    public function inicioPeriodoContrato(): ?Carbon
    {
        if (! $this->fecha_ingreso) {
            return null;
        }

        return app(ServicioVacaciones::class)->periodoContrato($this->fecha_ingreso->toDateString())[0];
    }

    public function finPeriodoContrato(): ?Carbon
    {
        if (! $this->fecha_ingreso) {
            return null;
        }

        return app(ServicioVacaciones::class)->periodoContrato($this->fecha_ingreso->toDateString())[1];
    }

    public function vigenciaContratoTexto(): ?string
    {
        $inicio = $this->inicioPeriodoContrato();
        $fin = $this->finPeriodoContrato();

        if (! $inicio || ! $fin) {
            return null;
        }

        return $inicio->format('d/m/Y').' al '.$fin->format('d/m/Y');
    }

    public function getDiasAsignadosAttribute(): int
    {
        if (! $this->fecha_ingreso) {
            return (int) ($this->attributes['dias_asignados'] ?? 0);
        }

        $vacaciones = app(ServicioVacaciones::class);

        return $vacaciones->diasAsignadosSegunAntiguedad(
            $this->tipo_contrato ?: Constantes::CONTRATO_TITULAR,
            $vacaciones->calcularAntiguedadAlInicioDeGestion($this->fecha_ingreso->toDateString())
        );
    }

    public function getDiasDisponiblesAttribute(): float
    {
        return max(0, (float) $this->dias_asignados - (float) $this->dias_utilizados);
    }

    public function getDiasExcedidosAttribute(): float
    {
        return max(0, (float) $this->dias_utilizados - (float) $this->dias_asignados);
    }

    public function tieneDiasExcedidos(): bool
    {
        return $this->dias_excedidos > 0;
    }

    public function getDiasPendientesAttribute(): float
    {
        return (float) $this->solicitudes()
            ->whereIn('estado', [
                Constantes::ESTADO_PENDIENTE,
                Constantes::ESTADO_PENDIENTE_AREA,
                Constantes::ESTADO_PENDIENTE_JEFATURA,
            ])
            ->sum('dias_solicitados');
    }

    public function textoDias(float $dias): string
    {
        $dias = round($dias, 1);
        if ($dias <= 0) {
            return '0 días';
        }
        $enteros = (int) floor($dias);
        $tieneMedio = abs($dias - $enteros - 0.5) < 0.05;

        if ($enteros === 0 && $tieneMedio) {
            return 'medio día';
        }
        if ($enteros === 1 && ! $tieneMedio) {
            return '1 día';
        }
        if ($enteros === 1 && $tieneMedio) {
            return '1 día y medio';
        }
        if (! $tieneMedio) {
            return $enteros.' días';
        }

        return $enteros.' días y medio';
    }

    public function getTextoDiasUtilizadosAttribute(): string
    {
        return $this->textoDias((float) $this->dias_utilizados);
    }

    public function getTextoDiasDisponiblesAttribute(): string
    {
        return $this->textoDias((float) $this->dias_disponibles);
    }
}
