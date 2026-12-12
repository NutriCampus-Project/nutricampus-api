<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Plato;
use App\Repositories\MenuRepository;
use App\Services\Menu\ValidacionMenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function __construct(
        private readonly ValidacionMenuService $validador,
        private readonly MenuRepository $menus,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $fecha = $request->query('fecha');
        $turno = $request->query('turno');

        if ($fecha !== null && $fecha !== '') {
            $errorFecha = $this->validador->validarFecha((string) $fecha);
            if ($errorFecha !== null) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => $errorFecha,
                ], 422);
            }
        }

        if ($turno !== null && $turno !== '') {
            $errorTurno = $this->validador->validarTurno((string) $turno);
            if ($errorTurno !== null) {
                return response()->json([
                    'estado' => 'ERROR',
                    'mensaje' => $errorTurno,
                ], 422);
            }
        }

        $lista = $this->menus->listar(
            is_string($fecha) ? $fecha : null,
            is_string($turno) ? $turno : null,
        );

        return response()->json([
            'estado' => 'OK',
            'total' => $lista->count(),
            'menus' => $lista->map(fn (Menu $menu): array => $this->formatearMenu($menu))->values()->all(),
        ], 200);
    }

    public function hoy(): JsonResponse
    {
        $fechaHoy = now()->toDateString();
        $lista = $this->menus->obtenerPorFecha($fechaHoy);

        return response()->json([
            'estado' => 'OK',
            'fecha' => $fechaHoy,
            'total' => $lista->count(),
            'menus' => $lista->map(fn (Menu $menu): array => $this->formatearMenu($menu))->values()->all(),
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validado = $this->validador->validarPayload($request->all());
        if ($validado['error'] !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validado['error'],
            ], 422);
        }

        $existente = $this->menus->buscarPorFechaYTurno($validado['fecha'], $validado['turno']);
        if ($existente !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Ya existe un menú para esa fecha y turno. Use PUT /api/menus/{id} para actualizarlo.',
                'menu_id' => $existente->id,
            ], 409);
        }

        $menu = $this->menus->crearConPlatos([
            'fecha' => $validado['fecha'],
            'turno' => $validado['turno'],
            'user_id' => $request->user()?->id,
        ], $validado['platos']);

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Menú diario publicado correctamente.',
            'menu' => $this->formatearMenu($menu),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $menu = $this->menus->buscarPorId($id);
        if ($menu === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Menú no encontrado.',
            ], 404);
        }

        $validado = $this->validador->validarPayload($request->all());
        if ($validado['error'] !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => $validado['error'],
            ], 422);
        }

        $duplicado = $this->menus->buscarPorFechaYTurno($validado['fecha'], $validado['turno'], $menu->id);
        if ($duplicado !== null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Ya existe otro menú para esa fecha y turno.',
                'menu_id' => $duplicado->id,
            ], 409);
        }

        $actualizado = $this->menus->actualizarConPlatos($menu, [
            'fecha' => $validado['fecha'],
            'turno' => $validado['turno'],
            'user_id' => $request->user()?->id ?? $menu->user_id,
        ], $validado['platos']);

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Menú diario actualizado correctamente.',
            'menu' => $this->formatearMenu($actualizado),
        ], 200);
    }

    public function destroy(int $id): JsonResponse
    {
        $menu = $this->menus->buscarPorId($id);
        if ($menu === null) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'Menú no encontrado.',
            ], 404);
        }

        $this->menus->eliminar($menu);

        return response()->json([
            'estado' => 'OK',
            'mensaje' => 'Menú eliminado correctamente.',
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearMenu(Menu $menu): array
    {
        return [
            'id' => $menu->id,
            'fecha' => $menu->fecha ? $menu->fecha->format('Y-m-d') : null,
            'turno' => $menu->turno,
            'publicado_por' => $menu->publicadoPor ? [
                'id' => $menu->publicadoPor->id,
                'nombre' => $menu->publicadoPor->name,
                'rol' => $menu->publicadoPor->rol,
            ] : null,
            'platos' => $menu->platos->map(fn (Plato $plato): array => [
                'id' => $plato->id,
                'nombre' => $plato->nombre,
                'descripcion' => $plato->descripcion,
                'ingredientes' => $plato->ingredientes,
            ])->values()->all(),
        ];
    }
}
