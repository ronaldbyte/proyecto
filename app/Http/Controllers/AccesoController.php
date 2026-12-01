<?php

namespace App\Http\Controllers;

use App\Http\Requests\IngresarRequest;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AccesoController extends Controller
{
    public function mostrarIngreso()
    {
        return view('acceso.ingresar');
    }

    public function consultarCodigo(Request $request)
    {
        $ci = trim((string) $request->input('ci'));

        if ($ci === '') {
            return response()->json([
                'exito' => false,
                'mensaje' => 'Por favor, ingrese su número de Cédula de Identidad (C.I.).',
            ], 422);
        }

        $usuarios = Usuario::with(['docente.carrera', 'docente.area', 'rol'])
            ->where('ci', $ci)
            ->get();

        if ($usuarios->isEmpty()) {
            return response()->json([
                'exito' => false,
                'mensaje' => 'No se encontró ningún docente registrado con el C.I. ingresado. Verifique su número o consulte con Jefatura de Personal.',
            ], 404);
        }

        $docentes = $usuarios->map(function ($u) {
            return [
                'nombre' => $u->docente?->nombre_completo ?? $u->nombreVisible(),
                'carrera' => $u->docente?->carrera?->nombre ?? ($u->docente?->area?->nombre ?? 'Universidad Nacional Siglo XX'),
                'cargo' => $u->docente?->cargo ?? ($u->rol?->nombre ?? 'Docente'),
                'codigo' => $u->codigo,
                'activo' => (bool) $u->activo,
            ];
        });

        return response()->json([
            'exito' => true,
            'docentes' => $docentes,
        ]);
    }

    public function ingresar(IngresarRequest $request)
    {
        $codigo = strtoupper(trim((string) $request->codigo));
        $usuario = Usuario::whereRaw('UPPER(codigo) = ?', [$codigo])->first();

        if (! $usuario || ! Hash::check($request->contrasena, $usuario->contrasena)) {
            return back()->withErrors([
                'codigo' => 'El código o la contraseña no son correctos.',
            ])->onlyInput('codigo');
        }

        if (! $usuario->activo) {
            return back()->withErrors([
                'codigo' => 'Su cuenta está desactivada. Consulte con Jefatura de Personal.',
            ])->onlyInput('codigo');
        }

        Auth::login($usuario, $request->boolean('recordarme'));
        $request->session()->regenerate();

        return redirect()->intended(route('panel'));
    }

    public function salir(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('ingresar')->with('exito', 'Sesión cerrada correctamente.');
    }

    public function editarContrasena()
    {
        $usuario = Auth::user()->load('docente');
        $requiereEmail = ! filled($usuario->email);
        $requiereTelefono = $usuario->docente !== null && ! filled($usuario->docente->telefono);

        return view('acceso.cambiar-contrasena', compact('usuario', 'requiereEmail', 'requiereTelefono'));
    }

    public function actualizarContrasena(Request $request)
    {
        $usuario = $request->user()->load('docente');
        $requiereEmail = ! filled($usuario->email);
        $requiereTelefono = $usuario->docente !== null && ! filled($usuario->docente->telefono);

        $reglas = [
            'contrasena_actual' => ['required'],
            'contrasena' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        $mensajes = [
            'contrasena.confirmed' => 'La confirmación de la contraseña no coincide.',
            'contrasena.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'email.required' => 'Debe ingresar su correo electrónico para recibir notificaciones.',
            'email.email' => 'Ingrese un correo electrónico válido.',
            'email.unique' => 'Ese correo electrónico ya está registrado para otro usuario.',
            'telefono.required' => 'Debe ingresar su número de celular.',
        ];

        if ($requiereEmail) {
            $reglas['email'] = [
                'required',
                'email',
                'max:150',
                Rule::unique('usuarios', 'email')->ignore($usuario->id),
            ];
        }

        if ($requiereTelefono) {
            $reglas['telefono'] = ['required', 'string', 'max:40'];
        }

        $request->validate($reglas, $mensajes);

        if (! Hash::check($request->contrasena_actual, $usuario->contrasena)) {
            return back()
                ->withErrors(['contrasena_actual' => 'La contraseña actual no es correcta.'])
                ->withInput($request->only('email', 'telefono'));
        }

        DB::transaction(function () use ($request, $usuario, $requiereEmail, $requiereTelefono) {
            if ($requiereEmail) {
                $usuario->email = trim((string) $request->email);
            }

            $usuario->contrasena = $request->contrasena;
            $usuario->debe_cambiar_contrasena = false;
            $usuario->save();

            if ($requiereTelefono && $usuario->docente) {
                $usuario->docente->update([
                    'telefono' => trim((string) $request->telefono),
                ]);
            }
        });

        $mensaje = ($requiereEmail || $requiereTelefono)
            ? 'Contraseña y datos de contacto guardados correctamente.'
            : 'Contraseña actualizada correctamente.';

        return redirect()->route('panel')->with('exito', $mensaje);
    }

    public function editarPerfil()
    {
        $usuario = Auth::user()->load(['rol', 'docente.carrera', 'docente.area']);

        return view('acceso.perfil', compact('usuario'));
    }

    public function actualizarFoto(Request $request)
    {
        $request->validate([
            'foto' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:3072'],
        ], [
            'foto.required' => 'Seleccione una imagen para su foto de perfil.',
            'foto.image' => 'El archivo debe ser una imagen válida.',
            'foto.mimes' => 'La imagen debe ser de formato JPG, PNG o WEBP.',
            'foto.max' => 'La imagen no debe pesar más de 3 MB.',
        ]);

        $usuario = $request->user();
        $archivo = $request->file('foto');

        $mime = $archivo->getMimeType() ?: 'image/jpeg';
        $contenido = file_get_contents($archivo->getRealPath());
        $base64 = 'data:'.$mime.';base64,'.base64_encode($contenido);

        $usuario->foto = $base64;
        $usuario->save();

        return back()->with('exito', 'Foto de perfil actualizada correctamente.');
    }

    public function eliminarFoto(Request $request)
    {
        $usuario = $request->user();
        $usuario->foto = null;
        $usuario->save();

        return back()->with('exito', 'Se restableció la silueta de perfil por defecto.');
    }
}
