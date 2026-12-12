<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ZonaCampus extends Model
{
    protected $table = 'zonas_campus';

    protected $fillable = [
        'nombre',
        'poligono',
        'margen_error_m',
        'activa',
    ];

    protected function casts(): array
    {
        return [
            'poligono' => 'array',
            'margen_error_m' => 'integer',
            'activa' => 'boolean',
        ];
    }
}
