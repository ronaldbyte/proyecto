@extends('layouts.principal')
@section('titulo', 'Configuración')
@section('subtitulo', ($usuario->debe_cambiar_contrasena || $requiereEmail || $requiereTelefono) ? 'Complete sus datos y cambie su contraseña inicial' : 'Seguridad de su cuenta')
@section('contenido')
@include('parciales.pestanas-configuracion')
<div class="tarjeta" style="max-width:480px;">
    @if($usuario->debe_cambiar_contrasena)
        <div class="alerta" style="margin-bottom: 16px;">
            @if($requiereEmail || $requiereTelefono)
                Por seguridad, cambie su contraseña inicial (su C.I.) y complete sus datos de contacto para continuar.
            @else
                Por seguridad, debe cambiar su contraseña inicial antes de continuar.
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('contrasena.actualizar') }}" autocomplete="off">
        @csrf
        @if($requiereEmail)
            <div class="campo">
                <label for="email">Correo electrónico</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="ejemplo@gmail.com" autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" required>
            </div>
        @endif
        @if($requiereTelefono)
            <div class="campo">
                <label for="telefono">Número de celular</label>
                <input id="telefono" type="text" name="telefono" value="{{ old('telefono') }}" placeholder="Ej. 71234567" autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" required>
            </div>
        @endif
        <div class="campo">
            <label for="contrasena_actual">Contraseña actual</label>
            <input id="contrasena_actual" type="password" name="contrasena_actual" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" required>
        </div>
        <div class="campo">
            <label for="contrasena">Nueva contraseña</label>
            <input id="contrasena" type="password" name="contrasena" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" required minlength="8">
        </div>
        <div class="campo">
            <label for="contrasena_confirmation">Confirmar nueva contraseña</label>
            <input id="contrasena_confirmation" type="password" name="contrasena_confirmation" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" required>
        </div>
        <button class="boton boton-principal" type="submit">
            {{ ($requiereEmail || $requiereTelefono) ? 'Guardar datos y contraseña' : 'Guardar contraseña' }}
        </button>
    </form>
</div>
@endsection
