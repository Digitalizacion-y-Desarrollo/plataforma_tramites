<?php

namespace Database\Seeders;

use App\Models\CampoCondicion;
use App\Models\CampoOpcion;
use App\Models\Formulario;
use App\Models\FormularioCampo;
use App\Models\FormularioEstado;
use App\Models\FormularioSeccion;
use App\Models\Tramite;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ConstanciaVecindadFormularioSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $tramite = Tramite::query()->where('clave', 'SHA/08/2026')->lockForUpdate()->firstOrFail();
            if ($tramite->nombre !== 'Constancia de Vecindad' || ! $tramite->departamento_accesos_id) {
                throw new RuntimeException('Revisa el nombre y el departamento del trámite de constancia de vecindad.');
            }

            $vinculos = DB::table('tramite_formulario')->where('tramite_id', $tramite->id)->get();
            if ($vinculos->isNotEmpty()) {
                $yaCreado = DB::table('auditorias')->where('accion', 'FORMULARIO_VECINDAD_CREADO')
                    ->whereIn('entidad_id', $vinculos->pluck('formulario_version_id'))->exists();
                if ($yaCreado) {
                    return;
                }
                throw new RuntimeException('El trámite ya tiene vínculos con formularios; no se modificaron.');
            }
            if (Formulario::withTrashed()->where('nombre', 'Constancia de Vecindad')->where('departamento_accesos_id', $tramite->departamento_accesos_id)->exists()) {
                throw new RuntimeException('Ya existe un formulario de constancia de vecindad; revisa sus datos antes de continuar.');
            }
            $estado = FormularioEstado::query()->where('clave', 'BORRADOR')->where('activo', true)->firstOrFail();
            $formulario = Formulario::create([
                'id' => (string) Str::uuid(),
                'nombre' => 'Constancia de Vecindad',
                'descripcion' => 'Documentos para acreditar la vecindad en Nezahualcóyotl y, cuando corresponda, documentación de dos testigos.',
                'departamento_accesos_id' => $tramite->departamento_accesos_id,
                'departamento_nombre_snapshot' => $tramite->departamento_nombre_snapshot,
            ]);
            $version = $formulario->versiones()->create([
                'id' => (string) Str::uuid(),
                'numero_version' => 1,
                'formulario_estado_id' => $estado->id,
            ]);

            $documentos = FormularioSeccion::create([
                'id' => (string) Str::uuid(), 'formulario_version_id' => $version->id,
                'clave' => 'documentos_solicitante', 'titulo' => 'Documentos del solicitante', 'orden' => 1, 'activo' => true,
                'descripcion' => 'El trámite es personal. Presenta los documentos en original y copia para cotejo. Lleva una fotografía reciente de estudio tamaño infantil, impresa en papel fotográfico mate, sin accesorios ni fondo de color; no se aceptan fotos de celular ni digitales. El comprobante de domicilio debe tener máximo tres meses, estar a tu nombre o coincidir con la credencial; puede ser de luz, teléfono, predio, agua, afore o correspondencia bancaria. Si es digital, imprímelo con firma, sello digital y código QR. No se aceptan comprobantes de Totalplay ni de izzi.',
            ]);
            $campos = [];
            foreach ([
                ['ine_solicitante', 'Credencial para votar actualizada y en buen estado, que demuestre residencia en Nezahualcóyotl', 'FILE'],
                ['comprobante_solicitante', 'Comprobante de domicilio reciente del solicitante', 'FILE'],
                ['direccion_oculta', '¿La dirección está oculta en tu credencial para votar?', 'RADIO'],
            ] as $orden => [$clave, $etiqueta, $tipo]) {
                $campos[$clave] = FormularioCampo::create([
                    'id' => (string) Str::uuid(), 'seccion_id' => $documentos->id, 'clave' => $clave,
                    'etiqueta' => $etiqueta, 'tipo' => $tipo, 'requerido' => true, 'orden' => $orden + 1, 'activo' => true,
                ]);
            }
            foreach (['Sí', 'No'] as $orden => $etiqueta) {
                CampoOpcion::create(['id' => (string) Str::uuid(), 'campo_id' => $campos['direccion_oculta']->id, 'valor' => (string) ($orden + 1), 'etiqueta' => $etiqueta, 'orden' => $orden + 1, 'activo' => true]);
            }

            $testigos = FormularioSeccion::create([
                'id' => (string) Str::uuid(), 'formulario_version_id' => $version->id,
                'clave' => 'testigos', 'titulo' => 'Testigos cuando la dirección está oculta', 'orden' => 2, 'activo' => true,
                'descripcion' => 'Si tu dirección está oculta en la credencial, presenta dos testigos: el primero debe vivir en tu misma casa y número oficial; el segundo, en tu misma calle pero en un número oficial distinto. Cada testigo debe presentar credencial vigente y actualizada y comprobante de domicilio de máximo tres meses a su nombre o coincidente con su credencial. Si la dirección de un testigo está oculta, su comprobante vigente debe estar a su nombre. Los comprobantes digitales deben imprimirse con firma, sello digital y código QR; no se aceptan Totalplay ni izzi.',
            ]);
            $orden = 0;
            foreach ([1 => 'Primer', 2 => 'Segundo'] as $numero => $titulo) {
                foreach ([
                    ["testigo_{$numero}_nombre", "{$titulo} testigo: nombre completo", 'TEXT'],
                    ["testigo_{$numero}_ine", "{$titulo} testigo: credencial para votar vigente y actualizada", 'FILE'],
                    ["testigo_{$numero}_comprobante", "{$titulo} testigo: comprobante de domicilio reciente", 'FILE'],
                ] as [$clave, $etiqueta, $tipo]) {
                    $campo = FormularioCampo::create([
                        'id' => (string) Str::uuid(), 'seccion_id' => $testigos->id, 'clave' => $clave,
                        'etiqueta' => $etiqueta, 'tipo' => $tipo, 'requerido' => true, 'orden' => ++$orden, 'activo' => true,
                    ]);
                    CampoCondicion::create([
                        'id' => (string) Str::uuid(), 'campo_destino_id' => $campo->id,
                        'campo_origen_id' => $campos['direccion_oculta']->id, 'operador' => 'EQUALS',
                        'valor_comparacion' => ['valor' => 'Sí'], 'accion' => 'SHOW',
                    ]);
                }
            }

            DB::table('tramite_formulario')->insert([
                'id' => (string) Str::uuid(), 'tramite_id' => $tramite->id, 'formulario_version_id' => $version->id,
                'fecha_inicio_vigencia' => now(), 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('auditorias')->insert([
                'id' => (string) Str::uuid(), 'actor_accesos_id' => 'SISTEMA', 'actor_nombre_snapshot' => 'Creación administrativa solicitada',
                'actor_departamento_snapshot' => $tramite->departamento_nombre_snapshot, 'accion' => 'FORMULARIO_VECINDAD_CREADO',
                'entidad' => 'FORMULARIO_VERSION', 'entidad_id' => $version->id, 'datos_anteriores' => null,
                'datos_nuevos' => json_encode(['formulario_id' => $formulario->id, 'tramite_id' => $tramite->id, 'estado' => 'BORRADOR'], JSON_THROW_ON_ERROR),
                'ip' => null, 'created_at' => now(),
            ]);
        });
    }
}
