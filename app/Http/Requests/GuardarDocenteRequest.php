<?php

namespace App\Http\Requests;

use App\Models\Carrera;
use App\Models\Rol;
use App\Soporte\Constantes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GuardarDocenteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->esJefatura() === true;
    }

    public function rules(): array
    {
        // Al editar, obtener el ID del usuario actual para ignorarlo en la unicidad del CI
        $docenteId = $this->route('docente')?->id;
        $usuarioId = $this->route('docente')?->usuario_id;

        return [
            'ci' => [
                'required',
                'string',
                'max:20',
                Rule::unique('usuarios', 'ci')->ignore($usuarioId),
            ],
            'nombres' => ['required', 'string', 'max:120'],
            'apellidos' => ['required', 'string', 'max:120'],
            'email' => [
                'nullable',
                'email',
                'max:150',
                Rule::unique('usuarios', 'email')->ignore($usuarioId),
            ],
            'telefono' => ['nullable', 'string', 'max:40'],
            'cargo' => ['required', 'string', 'max:120'],
            'tipo_contrato' => ['required', 'in:titular,contratado,interino,consultor'],
            'carrera_id' => ['required', 'exists:carreras,id'],
            'rol_id' => ['required', 'exists:roles,id'],
            'fecha_ingreso' => ['required', 'date', 'before_or_equal:today'],
            'contrasena' => ['nullable', 'string', 'min:5'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['carrera_id', 'rol_id'])) {
                return;
            }

            $carrera = Carrera::find($this->integer('carrera_id'));
            $rol = Rol::find($this->integer('rol_id'));

            if (! $carrera || ! $rol) {
                return;
            }

            $carreraEsperada = match ($rol->codigo) {
                Constantes::ROL_DIRECTOR_FPS => Constantes::CARRERA_FPS,
                Constantes::ROL_DIRECTOR_IDIOMAS => Constantes::CARRERA_IDIOMAS,
                default => null,
            };

            if ($carreraEsperada && $carrera->codigo !== $carreraEsperada) {
                $validator->errors()->add('carrera_id', 'El rol seleccionado debe estar asociado a su carrera correspondiente.');

                return;
            }

            if ($carrera->esCarreraEspecial() && in_array($rol->codigo, [
                Constantes::ROL_DIRECTOR_CARRERA,
                Constantes::ROL_DIRECTOR_AREA,
            ], true)) {
                $validator->errors()->add('rol_id', 'Esta carrera utiliza su rol de dirección específico.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'ci.required' => 'El carnet de identidad (CI) es obligatorio.',
            'ci.unique' => 'El carnet de identidad (CI) ya está registrado para otro usuario.',
            'nombres.required' => 'El nombre es obligatorio.',
            'apellidos.required' => 'El apellido es obligatorio.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.unique' => 'El correo electrónico ya está registrado para otro usuario.',
            'carrera_id.required' => 'Debe seleccionar una carrera.',
            'rol_id.required' => 'Debe seleccionar un rol.',
            'fecha_ingreso.required' => 'La fecha de ingreso es obligatoria.',
            'tipo_contrato.required' => 'Debe indicar el tipo de contrato.',
            'tipo_contrato.in' => 'El tipo de contrato no es válido.',
            'contrasena.min' => 'La contraseña debe tener al menos 5 caracteres.',
        ];
    }
}
