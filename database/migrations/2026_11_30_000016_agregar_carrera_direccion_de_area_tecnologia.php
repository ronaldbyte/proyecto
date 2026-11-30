<?php

use App\Models\Area;
use App\Models\Carrera;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $area = Area::where('codigo', 'TEC')->first();

        if (! $area) {
            $area = Area::create([
                'codigo' => 'TEC',
                'nombre' => 'Área Tecnología',
                'activo' => true,
            ]);
        }

        Carrera::updateOrCreate(
            ['codigo' => 'DAT'],
            [
                'area_id' => $area->id,
                'nombre' => 'Dirección de Área',
                'activo' => true,
            ]
        );
    }

    public function down(): void
    {
        Carrera::where('codigo', 'DAT')->delete();
    }
};
