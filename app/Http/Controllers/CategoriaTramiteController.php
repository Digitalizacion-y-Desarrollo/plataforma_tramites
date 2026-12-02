<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\CategoriaTramite;
use App\Models\Tramite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoriaTramiteController extends Controller
{
    public function index(): View
    {
        return view('categorias-tramites.index', [
            'categorias' => CategoriaTramite::query()->withCount('tramites')->orderBy('orden')->orderBy('nombre')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('categorias-tramites.form', ['categoria' => new CategoriaTramite(['activa' => true, 'orden' => 0])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);
        DB::transaction(function () use ($request, $datos): void {
            $categoria = CategoriaTramite::create($datos);
            Auditoria::registrar($request, 'CATEGORIA_TRAMITE_CREADA', 'CATEGORIA_TRAMITE', $categoria->id, null, $categoria->only(['nombre', 'descripcion', 'orden', 'activa']));
        });

        return redirect()->route('categorias-tramites.index')->with('success', 'La categoría se creó correctamente.');
    }

    public function edit(CategoriaTramite $categoria): View
    {
        return view('categorias-tramites.form', compact('categoria'));
    }

    public function update(Request $request, CategoriaTramite $categoria): RedirectResponse
    {
        $datos = $this->validar($request);
        DB::transaction(function () use ($request, $categoria, $datos): void {
            $anterior = $categoria->only(['nombre', 'descripcion', 'orden', 'activa']);
            $categoria->update($datos);
            Auditoria::registrar($request, 'CATEGORIA_TRAMITE_ACTUALIZADA', 'CATEGORIA_TRAMITE', $categoria->id, $anterior, $categoria->only(['nombre', 'descripcion', 'orden', 'activa']));
        });

        return redirect()->route('categorias-tramites.index')->with('success', 'La categoría se actualizó correctamente.');
    }

    public function editAsignacion(Tramite $tramite): View
    {
        return view('categorias-tramites.asignacion', [
            'tramite' => $tramite,
            'categorias' => CategoriaTramite::query()->orderBy('orden')->orderBy('nombre')->get(),
        ]);
    }

    public function editTramites(CategoriaTramite $categoria): View
    {
        $tramites = Tramite::query()->with('categoria')->orderBy('nombre')->get();
        $asignados = $tramites->where('categoria_tramite_id', $categoria->id)
            ->sortBy([['orden_categoria', 'asc'], ['nombre', 'asc']])->values();

        return view('categorias-tramites.tramites', compact('categoria', 'tramites', 'asignados'));
    }

    public function updateTramites(Request $request, CategoriaTramite $categoria): RedirectResponse
    {
        if ($request->input('lista_enviada') === '1') {
            $request->merge([
                'tramites' => $request->input('tramites', []),
                'asignados_originales' => $request->input('asignados_originales', []),
            ]);
        }
        $datos = $request->validate([
            'lista_enviada' => ['required', 'in:1'],
            'tramites' => ['present', 'array'],
            'tramites.*' => ['required', 'integer', 'distinct', Rule::exists('tramites', 'id')->whereNull('deleted_at')],
            'asignados_originales' => ['present', 'array'],
            'asignados_originales.*' => ['required', 'integer', 'distinct'],
        ]);

        DB::transaction(function () use ($request, $categoria, $datos): void {
            // Serializa las modificaciones de esta categoría, incluso cuando está vacía.
            CategoriaTramite::query()->whereKey($categoria->id)->lockForUpdate()->firstOrFail();
            $actuales = Tramite::query()->where('categoria_tramite_id', $categoria->id)->lockForUpdate()->get();
            $originales = collect($datos['asignados_originales'])->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($actuales->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all() !== $originales) {
                throw ValidationException::withMessages(['tramites' => 'La asignación cambió mientras editabas. Recarga la página antes de guardar.']);
            }

            $ids = collect($datos['tramites'])->map(fn ($id) => (int) $id);
            $seleccionados = Tramite::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            if ($seleccionados->count() !== $ids->count()) {
                throw ValidationException::withMessages(['tramites' => 'Uno de los trámites ya no está disponible. Recarga la página.']);
            }
            foreach ($actuales->whereNotIn('id', $ids) as $tramite) {
                $this->guardarAsignacion($request, $tramite, null, 0);
            }
            foreach ($ids as $indice => $id) {
                $this->guardarAsignacion($request, $seleccionados->get($id), $categoria->id, $indice + 1);
            }
        });

        return redirect()->route('categorias-tramites.tramites.edit', $categoria)->with('success', 'Los trámites de la categoría se actualizaron correctamente.');
    }

    private function guardarAsignacion(Request $request, Tramite $tramite, ?string $categoriaId, int $orden): void
    {
        $anterior = $tramite->only(['categoria_tramite_id', 'orden_categoria']);
        $tramite->update(['categoria_tramite_id' => $categoriaId, 'orden_categoria' => $orden]);
        $nuevo = $tramite->only(['categoria_tramite_id', 'orden_categoria']);
        if ($anterior != $nuevo) {
            Auditoria::registrar($request, 'TRAMITE_CATEGORIA_ACTUALIZADA', 'TRAMITE', (string) $tramite->id, $anterior, $nuevo);
        }
    }

    public function updateAsignacion(Request $request, Tramite $tramite): RedirectResponse
    {
        $datos = $request->validate([
            'categoria_tramite_id' => ['nullable', 'uuid', Rule::exists('categorias_tramites', 'id')],
            'orden_categoria' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);
        DB::transaction(function () use ($request, $tramite, $datos): void {
            $anterior = $tramite->only(['categoria_tramite_id', 'orden_categoria']);
            $tramite->update($datos);
            Auditoria::registrar($request, 'TRAMITE_CATEGORIA_ACTUALIZADA', 'TRAMITE', (string) $tramite->id, $anterior, $tramite->only(['categoria_tramite_id', 'orden_categoria']));
        });

        return redirect()->route('categorias-tramites.index')->with('success', 'La agrupación del trámite se actualizó correctamente.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:200'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'orden' => ['required', 'integer', 'min:0', 'max:1000000'],
            'activa' => ['required', 'boolean'],
        ]);
    }
}
