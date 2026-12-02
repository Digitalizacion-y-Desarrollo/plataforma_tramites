<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaTramite extends Model
{
    use HasUuids;

    protected $table = 'categorias_tramites';

    protected $fillable = ['nombre', 'descripcion', 'orden', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean', 'orden' => 'integer'];
    }

    public function tramites(): HasMany
    {
        return $this->hasMany(Tramite::class, 'categoria_tramite_id');
    }
}
