<?php

namespace App\Http\Controllers;

use App\Models\ZonaCampus;
use App\Repositories\ZonaCampusRepository;
use App\Services\Geolocalizacion\GeolocalizacionCampusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ZonaCampusController extends Controller
{
    public function __construct(
        private readonly ZonaCampusRepository $zonas,
        private readonly GeolocalizacionCampusService $geoService,
    ) {}

    public function index(): JsonResponse
    {
        $activas = $this->zonas->listarActivas();
        $principal = $activas->first();

        if ($principal === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No hay zonas de campus activas configuradas.',
            ], 404);
        }

        return response()->json([
            'estado' => 'OK',
            'zona' => $this->formatearZona($principal),
            'zonas' => $activas->map(fn (ZonaCampus $zona): array => $this->formatearZona($zona))->values()->all(),
        ], 200);
    }

    public function validar(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'latitud' => 'required|numeric|between:-90,90',
            'longitud' => 'required|numeric|between:-180,180',
        ], [
            'latitud.required' => 'La latitud es obligatoria.',
            'latitud.numeric' => 'La latitud debe ser un valor numérico.',
            'latitud.between' => 'La latitud debe estar entre -90 y 90.',
            'longitud.required' => 'La longitud es obligatoria.',
            'longitud.numeric' => 'La longitud debe ser un valor numérico.',
            'longitud.between' => 'La longitud debe estar entre -180 y 180.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validator->errors()->first(),
            ], 422);
        }

        $zona = $this->zonas->obtenerActiva();
        if ($zona === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No hay zonas de campus activas configuradas.',
            ], 404);
        }

        $resultado = $this->geoService->evaluarCoordenada(
            (float) $request->input('latitud'),
            (float) $request->input('longitud'),
            $zona,
        );

        return response()->json([
            'estado' => 'OK',
            'zona' => $zona->nombre,
            'dentro_campus' => $resultado['dentro_campus'],
            'distancia_borde_m' => $resultado['distancia_borde_m'],
            'margen_error_m' => $resultado['margen_error_m'],
            'mensaje' => $resultado['mensaje'],
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearZona(ZonaCampus $zona): array
    {
        return [
            'id' => $zona->id,
            'nombre' => $zona->nombre,
            'poligono' => $zona->poligono,
            'margen_error_m' => (int) $zona->margen_error_m,
            'activa' => (bool) $zona->activa,
        ];
    }
}
