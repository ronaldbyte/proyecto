@extends('layouts.principal')
@section('titulo', 'Notificaciones')
@section('contenido')
@php
    $idsNoLeidas = $idsNoLeidas ?? [];
    $etiquetasTipo = [
        'nueva_solicitud' => 'Nueva solicitud',
        'pendiente_area' => 'Pendiente de Director de Área',
        'pendiente_jefatura' => 'Pendiente de Jefatura',
        'aprobada' => 'Solicitud aprobada',
        'rechazada' => 'Solicitud rechazada',
        'recordatorio_jefatura' => 'Recordatorio de Jefatura',
    ];
@endphp
<div class="tarjeta">
    @forelse($notificaciones as $notificacion)
        @php
            $esReciente = in_array($notificacion->id, $idsNoLeidas, true);
            $etiquetaTipo = $etiquetasTipo[$notificacion->tipo] ?? ucfirst(str_replace('_', ' ', (string) $notificacion->tipo));
        @endphp
        <div style="padding:12px; border-bottom:1px solid var(--borde); {{ $esReciente ? 'background:#f7f9fd; border-radius:8px; margin-bottom:6px;' : '' }}">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <div>
                    <strong>{{ $notificacion->titulo }}</strong>
                    @if($esReciente)
                        <span class="estado estado-jefatura" style="margin-left:6px;">Nueva</span>
                    @endif
                </div>
                @if($notificacion->solicitud_id)
                    <a class="boton boton-suave" href="{{ route('solicitudes.ver', $notificacion->solicitud_id) }}">Ver solicitud</a>
                @endif
            </div>
            <p style="margin:6px 0;">{{ $notificacion->mensaje }}</p>
            <small style="color:var(--gris);">{{ $notificacion->created_at->format('d/m/Y H:i') }} · {{ $etiquetaTipo }}</small>
        </div>
    @empty
        <p class="vacio">No tiene notificaciones.</p>
    @endforelse
    <div class="paginacion">{{ $notificaciones->links() }}</div>
</div>
@endsection
