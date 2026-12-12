<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlimentoDetectado extends Model
{
    protected $table = 'alimentos_detectados';

    protected $fillable = [
        'analisis_nutricional_id',
        'nombre',
        'porcion_g',
        'calorias_kcal',
        'proteinas_g',
        'carbohidratos_g',
    ];

    protected function casts(): array
    {
        return [
            'porcion_g' => 'float',
            'calorias_kcal' => 'float',
            'proteinas_g' => 'float',
            'carbohidratos_g' => 'float',
        ];
    }

    public function analisis(): BelongsTo
    {
        return $this->belongsTo(AnalisisNutricional::class, 'analisis_nutricional_id');
    }
}
