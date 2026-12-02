<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DuplicarFormulariosConstanciasObraSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $origen = DB::table('tramites')->where('clave', 'LIC_UNICA_CONSTRUCCION')->whereNull('deleted_at')->lockForUpdate()->first();
            if (! $origen) {
                throw new RuntimeException('No se encontró la Licencia Única de Construcción.');
            }
            $vinculo = DB::table('tramite_formulario')->where('tramite_id', $origen->id)->where('activo', true)->first();
            $version = $vinculo ? DB::table('formulario_versiones')->where('id', $vinculo->formulario_version_id)->first() : null;
            $formulario = $version ? DB::table('formularios')->where('id', $version->formulario_id)->whereNull('deleted_at')->first() : null;
            if (! $formulario || DB::table('formulario_capturas_administrativas')->where('formulario_version_id', $version->id)->exists()) {
                throw new RuntimeException('El formulario origen no está disponible o tiene capturas administrativas que requieren revisión.');
            }
            $borrador = DB::table('formulario_estados')->where('clave', 'BORRADOR')->where('activo', true)->whereNull('deleted_at')->value('id');
            if (! $borrador) {
                throw new RuntimeException('No existe el estado BORRADOR activo.');
            }

            $destinos = [
                'DDU/05/2026' => 'Constancia de regularización',
                'DDU/07/2026' => 'Constancia de terminación de obra',
                'DDU/02/2026' => 'Cambio a régimen en condominio',
                'DDU/06/2026' => 'Constancia de suspensión de obra',
            ];
            foreach ($destinos as $clave => $nombre) {
                $tramite = DB::table('tramites')->where('clave', $clave)->where('nombre', $nombre)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $tramite || ! $tramite->departamento_accesos_id) {
                    throw new RuntimeException("El trámite {$clave} no existe o no tiene departamento.");
                }
                $existente = DB::table('tramite_formulario')->where('tramite_id', $tramite->id)->where('activo', true)->first();
                if ($existente) {
                    $formularioExistente = DB::table('formulario_versiones')->where('id', $existente->formulario_version_id)->value('formulario_id');
                    $auditado = $formularioExistente && DB::table('auditorias')->where('entidad', 'FORMULARIO')->where('entidad_id', $formularioExistente)
                        ->where('accion', 'FORMULARIO_DUPLICADO')->where('actor_accesos_id', 'SISTEMA')->exists();
                    if ($auditado && DB::table('formularios')->where('id', $formularioExistente)->where('nombre', $nombre)->whereNull('deleted_at')->exists()) {
                        continue;
                    }
                    throw new RuntimeException("El trámite {$nombre} ya tiene un formulario activo; no se reemplazó.");
                }
                if (DB::table('formularios')->where('nombre', $nombre)->whereNull('deleted_at')->exists()) {
                    throw new RuntimeException("Ya existe un formulario llamado {$nombre}; revisa antes de duplicar.");
                }

                $formularioId = (string) Str::uuid();
                $versionId = (string) Str::uuid();
                $this->copiar('formularios', $formulario, [
                    'id' => $formularioId, 'nombre' => $nombre, 'creado_por_accesos_id' => null,
                    'departamento_accesos_id' => $tramite->departamento_accesos_id,
                    'departamento_nombre_snapshot' => $tramite->departamento_nombre_snapshot,
                    'subdepartamento_accesos_id' => null, 'subdepartamento_nombre_snapshot' => null,
                ]);
                $this->copiar('formulario_versiones', $version, ['id' => $versionId, 'formulario_id' => $formularioId, 'numero_version' => 1, 'formulario_estado_id' => $borrador, 'fecha_publicacion' => null, 'creado_por_accesos_id' => null, 'publicado_por_accesos_id' => null]);

                $campos = [];
                foreach (DB::table('formulario_secciones')->where('formulario_version_id', $version->id)->get() as $seccion) {
                    $seccionId = (string) Str::uuid();
                    $this->copiar('formulario_secciones', $seccion, ['id' => $seccionId, 'formulario_version_id' => $versionId]);
                    foreach (DB::table('formulario_campos')->where('seccion_id', $seccion->id)->get() as $campo) {
                        $campoId = (string) Str::uuid();
                        $campos[$campo->id] = $campoId;
                        $this->copiar('formulario_campos', $campo, ['id' => $campoId, 'seccion_id' => $seccionId]);
                        foreach (DB::table('campo_opciones')->where('campo_id', $campo->id)->get() as $opcion) {
                            $this->copiar('campo_opciones', $opcion, ['id' => (string) Str::uuid(), 'campo_id' => $campoId]);
                        }
                    }
                }
                foreach ($campos as $campoId) {
                    $campo = DB::table('formulario_campos')->where('id', $campoId)->first();
                    if ($campo->configuracion !== null) {
                        $configuracion = json_decode($campo->configuracion, true, 512, JSON_THROW_ON_ERROR);
                        if (isset($configuracion['domicilio_origen_id'])) {
                            $referencia = $configuracion['domicilio_origen_id'];
                            if (! isset($campos[$referencia])) {
                                $claveOrigen = DB::table('formulario_campos')->where('id', $referencia)->value('clave');
                                $coincidencias = DB::table('formulario_campos')->whereIn('id', array_keys($campos))->where('clave', $claveOrigen)->pluck('id');
                                if (! $claveOrigen || $coincidencias->count() !== 1) {
                                    throw new RuntimeException('No se puede identificar el domicilio del mapa en la versión vigente.');
                                }
                                $referencia = $coincidencias->first();
                            }
                            $configuracion['domicilio_origen_id'] = $campos[$referencia];
                            DB::table('formulario_campos')->where('id', $campoId)->update(['configuracion' => json_encode($configuracion, JSON_THROW_ON_ERROR)]);
                        }
                    }
                }

                $grupos = [];
                foreach (DB::table('formulario_grupos_campos')->where('formulario_version_id', $version->id)->get() as $grupo) {
                    $grupos[$grupo->id] = (string) Str::uuid();
                    $this->copiar('formulario_grupos_campos', $grupo, ['id' => $grupos[$grupo->id], 'formulario_version_id' => $versionId]);
                    foreach (DB::table('formulario_grupo_campo')->where('grupo_id', $grupo->id)->get() as $miembro) {
                        $this->copiar('formulario_grupo_campo', $miembro, ['id' => (string) Str::uuid(), 'grupo_id' => $grupos[$grupo->id], 'campo_id' => $campos[$miembro->campo_id] ?? throw new RuntimeException('Grupo con campo externo a la versión.')]);
                    }
                }
                $condiciones = DB::table('campo_condiciones')->whereIn('campo_destino_id', array_keys($campos))->orWhereIn('grupo_destino_id', array_keys($grupos))->get();
                foreach ($condiciones as $condicion) {
                    $this->copiar('campo_condiciones', $condicion, [
                        'id' => (string) Str::uuid(),
                        'campo_origen_id' => $campos[$condicion->campo_origen_id] ?? throw new RuntimeException('Condición con origen externo a la versión.'),
                        'campo_destino_id' => $condicion->campo_destino_id ? ($campos[$condicion->campo_destino_id] ?? throw new RuntimeException('Condición con destino externo.')) : null,
                        'grupo_destino_id' => $condicion->grupo_destino_id ? ($grupos[$condicion->grupo_destino_id] ?? throw new RuntimeException('Condición con grupo externo.')) : null,
                    ]);
                }
                foreach (DB::table('requisito_documentos')->where('formulario_version_id', $version->id)->get() as $requisito) {
                    $this->copiar('requisito_documentos', $requisito, ['id' => (string) Str::uuid(), 'formulario_version_id' => $versionId]);
                }
                DB::table('tramite_formulario')->insert(['id' => (string) Str::uuid(), 'tramite_id' => $tramite->id, 'formulario_version_id' => $versionId, 'fecha_inicio_vigencia' => now(), 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('auditorias')->insert([
                    'id' => (string) Str::uuid(), 'actor_accesos_id' => 'SISTEMA', 'actor_nombre_snapshot' => 'Duplicación administrativa solicitada',
                    'actor_departamento_snapshot' => $tramite->departamento_nombre_snapshot, 'accion' => 'FORMULARIO_DUPLICADO',
                    'entidad' => 'FORMULARIO', 'entidad_id' => $formularioId,
                    'datos_anteriores' => json_encode(['formulario_origen_id' => $formulario->id, 'version_origen_id' => $version->id], JSON_THROW_ON_ERROR),
                    'datos_nuevos' => json_encode(['tramite_id' => $tramite->id, 'version_id' => $versionId, 'estado' => 'BORRADOR'], JSON_THROW_ON_ERROR),
                    'ip' => null, 'created_at' => now(),
                ]);
            }
        });
    }

    private function copiar(string $tabla, object $registro, array $cambios): void
    {
        DB::table($tabla)->insert(array_merge((array) $registro, ['created_at' => now(), 'updated_at' => now()], $cambios));
    }
}
