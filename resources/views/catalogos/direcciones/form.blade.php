@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <a href="{{ route('catalogo-direcciones.index') }}" class="text-sm font-semibold text-neza-wine hover:underline">Volver al catálogo de direcciones</a>
            <h1 class="mt-3 text-3xl font-bold text-neza-ink">{{ $direccion ? 'Editar dirección' : 'Nueva dirección' }}</h1>
            <p class="mt-2 text-sm text-neza-muted">Completa los datos de la oficina y sus medios de contacto.</p>
        </div>
        <form action="{{ $direccion ? route('catalogo-direcciones.update', $direccion) : route('catalogo-direcciones.store') }}" method="POST" data-catalogo-domicilio data-indice-url="{{ asset('data/capa.json') }}" data-coordenadas-url="{{ asset('data/coordenadas.json') }}" data-lugares-url="{{ asset('data/lugares-atencion.json') }}" class="rounded-xl border border-neza-line bg-white p-5 shadow-sm sm:p-7">
            @csrf
            @if ($direccion) @method('PUT') @endif
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach ([
                    'nombre_oficina' => ['Nombre de la oficina', 'text', 255],
                    'titular' => ['Titular', 'text', 255],
                    'dias_atencion' => ['Días de atención', 'text', 255],
                    'horario_atencion' => ['Horario de atención', 'text', 255],
                    'cp' => ['Código postal', 'text', 5],
                    'colonia' => ['Colonia', 'text', 255],
                    'domicilio' => ['Calle', 'text', 255],
                    'numero' => ['Número', 'text', 50],
                    'latitud' => ['Latitud', 'text', 20],
                    'longitud' => ['Longitud', 'text', 20],
                    'telefono' => ['Teléfono', 'tel', 255],
                    'correo_electronico' => ['Correo electrónico', 'text', 255],
                ] as $campo => [$etiqueta, $tipo, $maximo])
                    @if ($campo === 'cp')
                        <div class="sm:col-span-2"><label for="lugar-referencia" class="mb-1.5 block text-sm font-semibold text-neza-ink">Lugar conocido (opcional)</label><select id="lugar-referencia" data-lugar-referencia class="w-full rounded-lg border border-neza-line bg-white px-3 py-2.5 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine"><option value="">Capturar domicilio manualmente</option></select><p data-lugar-mensaje class="mt-1 text-xs text-neza-muted" aria-live="polite">Selecciona un lugar para completar el domicilio y las coordenadas. La colonia proviene de una capa provisional; verifica los datos.</p></div>
                    @endif
                    <div>
                        <label for="{{ $campo }}" class="mb-1.5 block text-sm font-semibold text-neza-ink">{{ $etiqueta }}</label>
                        <input id="{{ $campo }}" name="{{ $campo }}" type="{{ $tipo }}" maxlength="{{ $maximo }}" value="{{ old($campo, $direccion?->{$campo}) }}" @if (in_array($campo, ['latitud', 'longitud'])) inputmode="decimal" @endif @if ($campo === 'colonia') list="catalogo-colonias" @endif @if ($campo === 'domicilio') list="catalogo-calles" @endif @if ($campo === 'numero') list="catalogo-numeros" @endif @if ($errors->has($campo)) aria-invalid="true" aria-describedby="{{ $campo }}-error" @endif @class(['w-full rounded-lg border px-3 py-2.5 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine', 'border-rose-500' => $errors->has($campo), 'border-neza-line' => ! $errors->has($campo)])>
                        @if ($campo === 'colonia') <datalist id="catalogo-colonias"></datalist> @endif
                        @if ($campo === 'domicilio') <datalist id="catalogo-calles"></datalist><p class="mt-1 text-xs text-neza-muted">Selecciona o escribe la calle.</p> @endif
                        @if ($campo === 'numero') <datalist id="catalogo-numeros"></datalist> @endif
                        @error($campo) <p id="{{ $campo }}-error" class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
            <p data-catalogo-domicilio-mensaje aria-live="polite" class="mt-4 text-sm text-neza-muted">Ingresa el código postal para consultar las sugerencias de colonia y calle.</p>
            <div class="mt-6 flex flex-wrap justify-end gap-3 border-t border-neza-line pt-5">
                <a href="{{ route('catalogo-direcciones.index') }}" class="rounded-lg border border-neza-line px-4 py-2.5 text-sm font-semibold text-neza-ink hover:bg-neza-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Cancelar</a>
                <button type="submit" class="rounded-lg bg-neza-wine px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">{{ $direccion ? 'Guardar cambios' : 'Crear dirección' }}</button>
            </div>
        </form>
    </div>
@endsection
