<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $ahora = now();

        $areaSocial = DB::table('areas')->where('codigo', 'SOC')->first();
        $areaSocialId = $areaSocial?->id ?? DB::table('areas')->insertGetId([
            'codigo' => 'SOC',
            'nombre' => 'Área Sociales',
            'activo' => true,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);

        foreach ([
            ['codigo' => 'FPS', 'nombre' => 'Dirección de Formación Político Sindical (FPS)'],
            ['codigo' => 'IDI', 'nombre' => 'Idiomas'],
        ] as $carrera) {
            DB::table('carreras')->updateOrInsert(
                ['codigo' => $carrera['codigo']],
                [
                    'area_id' => $areaSocialId,
                    'nombre' => $carrera['nombre'],
                    'activo' => true,
                    'updated_at' => $ahora,
                    'created_at' => $ahora,
                ]
            );
        }

        foreach ([
            [
                'codigo' => 'director_fps',
                'nombre' => 'Director FPS',
                'descripcion' => 'Revisa solicitudes de la carrera FPS.',
            ],
            [
                'codigo' => 'director_idiomas',
                'nombre' => 'Director de Idiomas',
                'descripcion' => 'Revisa solicitudes de la carrera Idiomas.',
            ],
        ] as $rol) {
            DB::table('roles')->updateOrInsert(
                ['codigo' => $rol['codigo']],
                [
                    'nombre' => $rol['nombre'],
                    'descripcion' => $rol['descripcion'],
                    'updated_at' => $ahora,
                    'created_at' => $ahora,
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('roles')
            ->whereIn('codigo', ['director_fps', 'director_idiomas'])
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('usuarios')
                ->whereColumn('usuarios.rol_id', 'roles.id'))
            ->delete();

        DB::table('carreras')
            ->whereIn('codigo', ['FPS', 'IDI'])
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('docentes')
                ->whereColumn('docentes.carrera_id', 'carreras.id'))
            ->delete();
    }
};
