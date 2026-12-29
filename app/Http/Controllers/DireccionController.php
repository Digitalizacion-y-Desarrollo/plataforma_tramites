<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Direccion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class DireccionController extends Controller
{
    private const COLUMNAS = ['nombre_oficina', 'titular', 'dias_atencion', 'horario_atencion', 'domicilio', 'numero', 'colonia', 'cp', 'telefono', 'correo_electronico', 'latitud', 'longitud'];

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'orden' => ['nullable', 'in:nombre_oficina,titular,domicilio,colonia'],
            'direccion' => ['nullable', 'in:asc,desc'],
            'por_pagina' => ['nullable', 'integer', 'in:10,20,50'],
        ]);

        $busqueda = trim($filtros['buscar'] ?? '');
        $orden = $filtros['orden'] ?? 'nombre_oficina';
        $direccion = $filtros['direccion'] ?? 'asc';
        $direcciones = Direccion::query()
            ->when($busqueda !== '', function ($consulta) use ($busqueda): void {
                $consulta->where(function ($consulta) use ($busqueda): void {
                    foreach (['nombre_oficina', 'titular', 'domicilio', 'numero', 'colonia', 'cp', 'telefono', 'correo_electronico'] as $columna) {
                        $consulta->orWhere($columna, 'like', '%'.$busqueda.'%');
                    }
                });
            })
            ->orderBy($orden, $direccion)
            ->orderBy('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 20))
            ->withQueryString();

        return view('catalogos.direcciones.index', compact('direcciones', 'busqueda', 'orden', 'direccion'));
    }

    public function create(): View
    {
        return view('catalogos.direcciones.form', ['direccion' => null]);
    }

    public function createImportacion(Request $request): View
    {
        $preview = $request->session()->get('importacion_direcciones');
        if (($preview['actor'] ?? null) !== $request->session()->get('accesos.id')) {
            $preview = null;
        }

        return view('catalogos.direcciones.importar', compact('preview'));
    }

    public function plantilla(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $libro = new Spreadsheet;
            $hoja = $libro->getActiveSheet();
            $hoja->fromArray(self::COLUMNAS, null, 'A1');
            $hoja->getStyle('H:H')->getNumberFormat()->setFormatCode('@');
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, 'plantilla-direcciones.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function importar(Request $request): RedirectResponse
    {
        $request->session()->forget('importacion_direcciones');
        $request->validate(['archivo' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:2048']]);
        $archivo = $request->file('archivo')->getRealPath();
        $zip = new ZipArchive;
        if ($zip->open($archivo) !== true) {
            throw ValidationException::withMessages(['archivo' => 'El archivo no es un Excel válido.']);
        }
        if ($zip->numFiles > 1000) {
            $zip->close();
            throw ValidationException::withMessages(['archivo' => 'El archivo contiene demasiados elementos.']);
        }
        $tamanoDescomprimido = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $tamanoDescomprimido += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($tamanoDescomprimido > 20 * 1024 * 1024) {
            throw ValidationException::withMessages(['archivo' => 'El contenido del archivo es demasiado grande.']);
        }

        try {
            if (IOFactory::identify($archivo) !== 'Xlsx') {
                throw new \RuntimeException('Formato incorrecto');
            }
            $lector = IOFactory::createReader('Xlsx');
            $lector->setReadDataOnly(true);
            $libro = $lector->load($archivo);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['archivo' => 'No fue posible leer el archivo Excel.']);
        }

        try {
            $hoja = $libro->getSheet(0);
            $ultimaFila = $hoja->getHighestDataRow();
            $ultimaColumna = $hoja->getHighestDataColumn();
            if ($ultimaFila > 1001 || ! in_array($ultimaColumna, ['J', 'L'], true)) {
                throw ValidationException::withMessages(['archivo' => 'La hoja debe tener las columnas de la plantilla y un máximo de 1000 registros.']);
            }
            $columnas = $ultimaColumna === 'J' ? array_slice(self::COLUMNAS, 0, 10) : self::COLUMNAS;
            $filas = [];
            for ($fila = 1; $fila <= $ultimaFila; $fila++) {
                $valores = [];
                foreach (range('A', $ultimaColumna) as $columna) {
                    $celda = $hoja->getCell($columna.$fila);
                    if ($celda->getDataType() === DataType::TYPE_FORMULA) {
                        throw ValidationException::withMessages(['archivo' => "La fila {$fila} contiene una fórmula. Usa valores de texto."]);
                    }
                    $valor = $celda->getValue();
                    if ($valor !== null && ! is_scalar($valor)) {
                        throw ValidationException::withMessages(['archivo' => "La fila {$fila} contiene un valor no válido."]);
                    }
                    $valores[] = trim((string) ($valor ?? ''));
                }
                if ($fila === 1) {
                    if ($valores !== $columnas) {
                        throw ValidationException::withMessages(['archivo' => 'Los encabezados no coinciden con la plantilla. Descarga la plantilla y conserva su primera fila.']);
                    }

                    continue;
                }
                if (count(array_filter($valores, fn (string $valor): bool => $valor !== '')) === 0) {
                    continue;
                }
                $datos = array_combine($columnas, array_map(fn (string $valor) => $valor === '' ? null : $valor, $valores));
                $validacion = Validator::make($datos, [
                    ...$this->reglas(),
                    'latitud' => ['nullable', 'regex:/^-?\d{1,2}(?:\.\d{1,8})?$/'],
                    'longitud' => ['nullable', 'regex:/^-?\d{1,3}(?:\.\d{1,8})?$/'],
                ]);
                if ($validacion->fails()) {
                    throw ValidationException::withMessages(['archivo' => "Fila {$fila}: ".$validacion->errors()->first()]);
                }
                $filas[] = $validacion->validated();
            }
            if ($filas === []) {
                throw ValidationException::withMessages(['archivo' => 'El archivo no contiene registros para importar.']);
            }
        } finally {
            $libro->disconnectWorksheets();
        }

        $request->session()->put('importacion_direcciones', [
            'id' => (string) Str::uuid(),
            'actor' => $request->session()->get('accesos.id'),
            'filas' => $filas,
        ]);

        return redirect()->route('catalogo-direcciones.importar.create');
    }

    public function guardarImportacion(Request $request): RedirectResponse
    {
        $preview = $request->session()->get('importacion_direcciones');
        if (! is_array($preview) || ($preview['actor'] ?? null) !== $request->session()->get('accesos.id') || ! is_string($preview['id'] ?? null) || ! is_string($request->input('importacion_id')) || ! hash_equals($preview['id'], $request->input('importacion_id'))) {
            return redirect()->route('catalogo-direcciones.importar.create')->withErrors(['archivo' => 'La vista previa ya no está disponible. Selecciona el archivo nuevamente.']);
        }
        $filas = $preview['filas'];
        DB::transaction(function () use ($request, $filas): void {
            foreach ($filas as $datos) {
                $direccion = Direccion::create($datos);
                Auditoria::registrar($request, 'DIRECCION_CREADA', 'direcciones', $direccion->id, null, $datos);
            }
        });
        $request->session()->forget('importacion_direcciones');

        return redirect()->route('catalogo-direcciones.index')->with('success', 'Se importaron '.count($filas).' direcciones correctamente.');
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        DB::transaction(function () use ($request, $datos): void {
            $direccion = Direccion::create($datos);
            Auditoria::registrar($request, 'DIRECCION_CREADA', 'direcciones', $direccion->id, null, $datos);
        });

        return redirect()->route('catalogo-direcciones.index')->with('success', 'La dirección se creó correctamente.');
    }

    public function edit(Direccion $direccion): View
    {
        return view('catalogos.direcciones.form', compact('direccion'));
    }

    public function update(Request $request, Direccion $direccion): RedirectResponse
    {
        $datos = $this->validar($request);
        DB::transaction(function () use ($request, $direccion, $datos): void {
            $anteriores = $direccion->only(array_keys($datos));
            $direccion->update($datos);
            Auditoria::registrar($request, 'DIRECCION_ACTUALIZADA', 'direcciones', $direccion->id, $anteriores, $datos);
        });

        return redirect()->route('catalogo-direcciones.index')->with('success', 'La dirección se actualizó correctamente.');
    }

    public function destroy(Request $request, Direccion $direccion): RedirectResponse
    {
        if ($direccion->tramites()->withTrashed()->exists()) {
            return back()->withErrors(['direccion' => 'No se puede eliminar la dirección porque está asociada a un trámite.']);
        }

        DB::transaction(function () use ($request, $direccion): void {
            Auditoria::registrar($request, 'DIRECCION_ELIMINADA', 'direcciones', $direccion->id, $direccion->only($direccion->getFillable()), null);
            $direccion->delete();
        });

        return redirect()->route('catalogo-direcciones.index')->with('success', 'La dirección se eliminó correctamente.');
    }

    private function validar(Request $request): array
    {
        return $request->validate($this->reglas());
    }

    private function reglas(): array
    {
        return [
            'nombre_oficina' => ['nullable', 'string', 'max:255'],
            'titular' => ['nullable', 'string', 'max:255'],
            'dias_atencion' => ['nullable', 'string', 'max:255'],
            'horario_atencion' => ['nullable', 'string', 'max:255'],
            'domicilio' => ['nullable', 'string', 'max:255'],
            'numero' => ['nullable', 'string', 'max:50'],
            'colonia' => ['nullable', 'string', 'max:255'],
            'cp' => ['nullable', 'string', 'max:5'],
            'telefono' => ['nullable', 'string', 'max:255'],
            'correo_electronico' => ['nullable', 'string', 'max:255'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90', 'decimal:0,8'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180', 'decimal:0,8'],
        ];
    }
}
