<?php

namespace App\Repositories;

use App\Models\AnalisisNutricional;
use App\Models\User;
use App\Services\VisionIA\ResultadoVision;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class HistorialRepository
{
    public function guardarAnalisis(
        User $usuario,
        ResultadoVision $resultado,
        ?float $latitud = null,
        ?float $longitud = null
    ): AnalisisNutricional {
        return DB::transaction(function () use ($usuario, $resultado, $latitud, $longitud): AnalisisNutricional {
            $analisis = AnalisisNutricional::create([
                'user_id' => $usuario->id,
                'archivo' => $resultado->archivo,
                'tamano_kb' => $resultado->tamanoKb,
                'proveedor' => $resultado->proveedor,
                'confianza' => $resultado->confianza,
                'latitud' => $latitud,
                'longitud' => $longitud,
                'calorias_kcal' => $resultado->caloriasKcal,
                'proteinas_g' => $resultado->proteinasG,
                'carbohidratos_g' => $resultado->carbohidratosG,
                'evaluacion_nutricional' => $resultado->evaluacionNutricional,
            ]);

            if (! empty($resultado->alimentos)) {
                $analisis->alimentos()->createMany($resultado->alimentos);
            }

            return $analisis->load('alimentos');
        });
    }

    /**
     * @return Collection<int, AnalisisNutricional>
     */
    public function listarPorUsuario(int $userId, int $limite = 50): Collection
    {
        return AnalisisNutricional::with('alimentos')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
    }

    public function buscarPorIdYUsuario(int $id, int $userId): ?AnalisisNutricional
    {
        return AnalisisNutricional::with('alimentos')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();
    }

    public function eliminarPorIdYUsuario(int $id, int $userId): bool
    {
        $analisis = AnalisisNutricional::where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if ($analisis === null) {
            return false;
        }

        $analisis->delete();

        return true;
    }
}
