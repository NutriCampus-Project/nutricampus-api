<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Plato extends Model
{
    protected $table = 'platos';

    protected $fillable = [
        'menu_id',
        'nombre',
        'descripcion',
        'ingredientes',
    ];

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'menu_id');
    }
}
