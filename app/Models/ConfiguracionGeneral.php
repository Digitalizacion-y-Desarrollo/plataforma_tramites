<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ConfiguracionGeneral extends Model
{
    use HasUuids;

    public const AVISO_PREDETERMINADO = 'Consulta requisitos y costos antes de iniciar. La información de cada trámite indica su modalidad vigente.';

    protected $table = 'configuraciones_generales';

    protected $fillable = ['origen_ficha_pago', 'portada_storage_key', 'aviso_importante'];
}
