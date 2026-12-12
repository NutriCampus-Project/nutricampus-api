<?php

namespace App\Repositories;

use App\Models\ZonaCampus;
use Illuminate\Database\Eloquent\Collection;

class ZonaCampusRepository
{
    public function obtenerActiva(): ?ZonaCampus
    {
        return ZonaCampus::where('activa', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * @return Collection<int, ZonaCampus>
     */
    public function listarActivas(): Collection
    {
        return ZonaCampus::where('activa', true)
            ->orderBy('id')
            ->get();
    }
}
