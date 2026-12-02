<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\ConfiguracionGeneral;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AvisoImportanteController extends Controller
{
    public function edit(): View
    {
        $configuracion = ConfiguracionGeneral::query()->first()
            ?? new ConfiguracionGeneral(['aviso_importante' => ConfiguracionGeneral::AVISO_PREDETERMINADO]);

        return view('admin.avisos-importantes.edit', compact('configuracion'));
    }

    public function update(Request $request): RedirectResponse
    {
        $datos = $request->validate(['aviso_importante' => ['nullable', 'string', 'max:500']]);
        $aviso = trim($datos['aviso_importante'] ?? '');

        DB::transaction(function () use ($request, $aviso): void {
            $configuracion = ConfiguracionGeneral::query()->firstOrNew();
            $anterior = $configuracion->exists ? $configuracion->aviso_importante : ConfiguracionGeneral::AVISO_PREDETERMINADO;
            $configuracion->fill(['aviso_importante' => $aviso !== '' ? $aviso : null])->save();
            Auditoria::registrar($request, 'AVISO_IMPORTANTE_ACTUALIZADO', 'configuraciones_generales', $configuracion->id, ['aviso_importante' => $anterior], ['aviso_importante' => $configuracion->aviso_importante]);
        });

        return redirect()->route('avisos-importantes.edit')->with('success', 'El aviso importante se actualizó correctamente.');
    }
}
