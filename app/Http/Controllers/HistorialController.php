<?php

namespace App\Http\Controllers;

use App\Models\AlimentoDetectado;
use App\Models\AnalisisNutricional;
use App\Repositories\HistorialRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HistorialController extends Controller
{
    public function __construct(
        private readonly HistorialRepository $historial,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $limite = max(1, min(100, (int) $request->query('limite', 50)));
        $registros = $this->historial->listarPorUsuario((int) $request->user()->id, $limite);

        return response()->json([
            'estado' => 'OK',
            'total' => $registros->count(),
            'historial' => $registros->map(fn (AnalisisNutricional $item): array => $this->formatearAnalisis($item))->values()->all(),
        ], 200);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $analisis = $this->historial->buscarPorIdYUsuario($id, (int) $request->user()->id);
        if ($analisis === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Análisis nutricional no encontrado.',
            ], 404);
        }

        return response()->json([
            'estado' => 'OK',
            'analisis' => $this->formatearAnalisis($analisis),
        ], 200);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $eliminado = $this->historial->eliminarPorIdYUsuario($id, (int) $request->user()->id);
        if (! $eliminado) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Análisis nutricional no encontrado.',
            ], 404);
        }

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Análisis nutricional eliminado del historial.',
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearAnalisis(AnalisisNutricional $item): array
    {
        return [
            'id' => $item->id,
            'archivo' => $item->archivo,
            'imagen_url' => $item->imagen_path ? Storage::disk('public')->url($item->imagen_path) : null,
            'tamano_kb' => (int) $item->tamano_kb,
            'proveedor' => $item->proveedor,
            'confianza' => (float) $item->confianza,
            'latitud' => $item->latitud !== null ? (float) $item->latitud : null,
            'longitud' => $item->longitud !== null ? (float) $item->longitud : null,
            'calorias_kcal' => (float) $item->calorias_kcal,
            'proteinas_g' => (float) $item->proteinas_g,
            'carbohidratos_g' => (float) $item->carbohidratos_g,
            'evaluacion_nutricional' => $item->evaluacion_nutricional,
            'alimentos' => $item->alimentos->map(fn (AlimentoDetectado $alimento): array => [
                'id' => $alimento->id,
                'nombre' => $alimento->nombre,
                'porcion_g' => (float) $alimento->porcion_g,
                'calorias_kcal' => (float) $alimento->calorias_kcal,
                'proteinas_g' => (float) $alimento->proteinas_g,
                'carbohidratos_g' => (float) $alimento->carbohidratos_g,
            ])->values()->all(),
            'created_at' => $item->created_at?->toIso8601String(),
        ];
    }
}
