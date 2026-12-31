@extends('layouts.principal')
@section('titulo', 'Control de boletas')
@section('contenido')
<div class="acciones" style="justify-content: space-between; align-items: center; margin-bottom: 16px;">
    <div>
        <h2 style="margin: 0;">Control de boletas de vacaciones</h2>
        <p style="margin: 4px 0 0; color: var(--gris);">El clic en Imprimir se registra como boleta entregada para la gestión seleccionada.</p>
    </div>
    <a class="boton boton-suave" href="{{ route('panel') }}">Volver al panel</a>
</div>

@if(session('exito'))
    <div class="alerta">{{ session('exito') }}</div>
@endif

<form class="filtros" method="GET" action="{{ route('jefatura.boletas') }}" style="margin-bottom: 16px;">
    <label for="gestion">Gestión</label>
    <input id="gestion" name="gestion" value="{{ $gestion }}" maxlength="50" required>
    <button class="boton boton-azul" type="submit">Consultar</button>
</form>

<div class="rejilla rejilla-3" style="gap: 12px; margin-bottom: 16px;">
    <div class="tarjeta metrica" style="margin: 0 !important;"><span>Docentes con derecho a boleta</span><strong>{{ $total }}</strong></div>
    <div class="tarjeta metrica" style="margin: 0 !important;"><span>Entregadas / registradas</span><strong id="total-entregadas">{{ $entregadas }}</strong></div>
    <div class="tarjeta metrica" style="margin: 0 !important;"><span>Pendientes</span><strong id="total-pendientes">{{ $pendientes }}</strong></div>
</div>

<div class="tarjeta">
    <table class="tabla">
        <thead>
            <tr>
                <th>Código</th>
                <th>Docente</th>
                <th>Carrera</th>
                <th>Estado</th>
                <th>Registro</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($docentes as $docente)
                <tr>
                    <td>{{ $docente->usuario?->codigo ?? '—' }}</td>
                    <td>{{ $docente->nombre_completo }}</td>
                    <td>{{ $docente->carrera?->nombre ?? '—' }}</td>
                    <td>
                        @if($docente->boleta_entregada)
                            <span class="estado estado-aprobada">Entregada</span>
                        @else
                            <span class="estado estado-pendiente">Pendiente</span>
                        @endif
                    </td>
                    <td>
                        @if($docente->boleta_entregada_en)
                            {{ $docente->boleta_entregada_en->format('d/m/Y H:i') }}
                            @if($docente->boleta_entregada_por)
                                <small>por {{ $docente->boleta_entregada_por }}</small>
                            @endif
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        @if(! $docente->boleta_entregada)
                            <form method="POST" action="{{ route('jefatura.boletas.entregar', $docente) }}">
                                @csrf
                                <input type="hidden" name="gestion" value="{{ $gestion }}">
                                <button class="boton boton-suave" type="submit">Registrar entrega previa</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="vacio">No hay docentes con derecho a boleta.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection