<?php

namespace App\Repositories;

use App\Models\Menu;
use App\Services\Menu\ValidacionMenuService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class MenuRepository
{
    private const ORDEN_TURNOS = [
        'Desayuno' => 1,
        'Almuerzo' => 2,
    ];

    /**
     * @return Collection<int, Menu>
     */
    public function listar(?string $fecha = null, ?string $turno = null): Collection
    {
        $query = Menu::with(['platos', 'publicadoPor:id,name,email,rol'])
            ->whereIn('turno', ValidacionMenuService::TURNOS_VALIDOS)
            ->orderByDesc('fecha');

        if ($fecha !== null && $fecha !== '') {
            $query->whereDate('fecha', $fecha);
        }

        if ($turno !== null && $turno !== '') {
            $query->where('turno', $turno);
        }

        return $this->ordenarPorTurno($query->get());
    }

    /**
     * @return Collection<int, Menu>
     */
    public function obtenerPorFecha(string $fecha): Collection
    {
        $menus = Menu::with(['platos', 'publicadoPor:id,name,email,rol'])
            ->whereIn('turno', ValidacionMenuService::TURNOS_VALIDOS)
            ->whereDate('fecha', $fecha)
            ->get();

        return $this->ordenarPorTurno($menus);
    }

    public function buscarPorId(int $id): ?Menu
    {
        return Menu::with(['platos', 'publicadoPor:id,name,email,rol'])->find($id);
    }

    public function buscarPorFechaYTurno(string $fecha, string $turno, ?int $excluirId = null): ?Menu
    {
        $query = Menu::whereDate('fecha', $fecha)
            ->where('turno', $turno);

        if ($excluirId !== null) {
            $query->where('id', '!=', $excluirId);
        }

        return $query->first();
    }

    /**
     * @param  array{fecha: string, turno: string, user_id: ?int}  $datosMenu
     * @param  list<array{nombre: string, descripcion: ?string, ingredientes: string}>  $platos
     */
    public function crearConPlatos(array $datosMenu, array $platos): Menu
    {
        return DB::transaction(function () use ($datosMenu, $platos): Menu {
            $menu = Menu::create($datosMenu);
            $menu->platos()->createMany($platos);

            return $menu->load(['platos', 'publicadoPor:id,name,email,rol']);
        });
    }

    /**
     * @param  array{fecha: string, turno: string, user_id: ?int}  $datosMenu
     * @param  list<array{nombre: string, descripcion: ?string, ingredientes: string}>  $platos
     */
    public function actualizarConPlatos(Menu $menu, array $datosMenu, array $platos): Menu
    {
        return DB::transaction(function () use ($menu, $datosMenu, $platos): Menu {
            $menu->fill($datosMenu);
            $menu->save();

            $menu->platos()->delete();
            $menu->platos()->createMany($platos);

            return $menu->load(['platos', 'publicadoPor:id,name,email,rol']);
        });
    }

    public function eliminar(Menu $menu): void
    {
        $menu->delete();
    }

    /**
     * @param  Collection<int, Menu>  $menus
     * @return Collection<int, Menu>
     */
    private function ordenarPorTurno(Collection $menus): Collection
    {
        return $menus->sortBy(function (Menu $menu): string {
            $fecha = $menu->fecha ? $menu->fecha->format('Y-m-d') : '0000-00-00';
            $peso = self::ORDEN_TURNOS[$menu->turno] ?? 99;

            return sprintf('%s_%02d_%08d', $fecha, $peso, $menu->id);
        })->values();
    }
}
