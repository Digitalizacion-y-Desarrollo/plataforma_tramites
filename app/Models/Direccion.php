<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Direccion extends Model
{
    use HasUuids;

    protected $table = 'direcciones';

    protected $fillable = [
        'nombre_oficina', 'titular', 'dias_atencion', 'horario_atencion',
        'domicilio', 'numero', 'colonia', 'cp', 'telefono', 'correo_electronico', 'latitud', 'longitud',
    ];

    public function tramites(): HasMany
    {
        return $this->hasMany(Tramite::class);
    }
}
