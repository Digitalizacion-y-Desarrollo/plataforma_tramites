@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-2xl space-y-6">
        <div>
            <a href="{{ route('catalogo-direcciones.index') }}" class="text-sm font-semibold text-neza-wine hover:underline">Volver al catálogo de direcciones</a>
            <h1 class="mt-3 text-3xl font-bold text-neza-ink">Importar direcciones</h1>
            <p class="mt-2 text-sm text-neza-muted">Agrega varias oficinas desde un archivo de Excel.</p>
        </div>
        <div class="rounded-xl border border-neza-line bg-white p-5 shadow-sm sm:p-7">
            <h2 class="text-lg font-bold text-neza-ink">Prepara tu archivo</h2>
            <p class="mt-2 text-sm text-neza-muted">Descarga la plantilla, conserva los encabezados y captura una oficina por fila. Puedes dejar campos vacíos. Escribe el código postal como texto para conservar los ceros iniciales. Para latitud y longitud usa números decimales con punto y hasta ocho decimales. Se admiten hasta 1,000 registros por archivo.</p>
            <a href="{{ route('catalogo-direcciones.plantilla') }}" class="mt-4 inline-flex rounded-lg border border-neza-line px-4 py-2.5 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Descargar plantilla Excel</a>
            <form action="{{ route('catalogo-direcciones.importar.store') }}" method="POST" enctype="multipart/form-data" class="mt-6 space-y-4 border-t border-neza-line pt-5">
                @csrf
                <div>
                    <label for="archivo" class="mb-1.5 block text-sm font-semibold text-neza-ink">Archivo Excel (.xlsx)</label>
                    <input id="archivo" name="archivo" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required @if ($errors->has('archivo')) aria-invalid="true" aria-describedby="archivo-error" @endif class="block w-full rounded-lg border border-neza-line px-3 py-2.5 text-sm file:mr-3 file:border-0 file:bg-neza-wine-soft file:px-3 file:py-1 file:text-neza-wine focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">
                    <p class="mt-1 text-xs text-neza-muted">Tamaño máximo: 2 MB. Cada importación agrega registros nuevos.</p>
                    @error('archivo') <p id="archivo-error" class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <a href="{{ route('catalogo-direcciones.index') }}" class="rounded-lg border border-neza-line px-4 py-2.5 text-sm font-semibold text-neza-ink hover:bg-neza-canvas">Cancelar</a>
                    <button type="submit" class="rounded-lg bg-neza-wine px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Revisar archivo</button>
                </div>
            </form>
            @if ($preview)
                <button type="button" data-modal-open="vista-previa-direcciones" class="mt-4 text-sm font-semibold text-neza-wine hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Volver a ver los datos pendientes</button>
            @endif
        </div>
    </div>
    @if ($preview)
        <dialog id="vista-previa-direcciones" open aria-labelledby="titulo-vista-previa-direcciones" class="fixed inset-0 m-auto max-h-[90vh] w-[95vw] max-w-6xl overflow-y-auto rounded-xl border border-neza-line bg-white p-0 shadow-xl backdrop:bg-neza-ink/40">
            <div class="border-b border-neza-line px-5 py-4 sm:px-6">
                <h2 id="titulo-vista-previa-direcciones" class="text-xl font-bold text-neza-ink">Revisa las direcciones</h2>
                <p class="mt-1 text-sm text-neza-muted">Se guardarán {{ count($preview['filas']) }} registros. Revisa todos los datos antes de continuar.</p>
            </div>
            <div class="overflow-x-auto px-5 py-4 sm:px-6">
                <table class="w-full min-w-[1100px] text-left text-sm">
                    <thead class="border-b border-neza-line text-neza-ink"><tr>
                        @foreach (['Oficina', 'Titular', 'Días de atención', 'Horario', 'Calle', 'Número', 'Colonia', 'CP', 'Teléfono', 'Correo electrónico', 'Latitud', 'Longitud'] as $etiqueta)
                            <th scope="col" class="px-3 py-2 font-semibold">{{ $etiqueta }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-neza-line text-neza-muted">
                        @foreach ($preview['filas'] as $fila)
                            <tr>@foreach (['nombre_oficina', 'titular', 'dias_atencion', 'horario_atencion', 'domicilio', 'numero', 'colonia', 'cp', 'telefono', 'correo_electronico', 'latitud', 'longitud'] as $campo)<td class="px-3 py-3 align-top">{{ $fila[$campo] ?? '' }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap justify-end gap-3 border-t border-neza-line px-5 py-4 sm:px-6">
                <button type="button" data-modal-close="vista-previa-direcciones" class="rounded-lg border border-neza-line px-4 py-2.5 text-sm font-semibold text-neza-ink hover:bg-neza-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Cerrar</button>
                <form action="{{ route('catalogo-direcciones.importar.guardar') }}" method="POST">
                    @csrf
                    <input type="hidden" name="importacion_id" value="{{ $preview['id'] }}">
                    <button type="submit" class="rounded-lg bg-neza-wine px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Guardar direcciones</button>
                </form>
            </div>
        </dialog>
    @endif
@endsection
