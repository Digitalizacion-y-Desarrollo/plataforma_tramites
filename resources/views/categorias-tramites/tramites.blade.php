@extends('layouts.app')

@section('content')
@php
    $seleccionAnterior = old('tramites');
    $seleccion = is_array($seleccionAnterior)
        ? collect($seleccionAnterior)->map(fn ($id) => $tramites->firstWhere('id', $id))->filter()->unique('id')->values()
        : $asignados;
    $disponibles = $tramites->whereNotIn('id', $seleccion->pluck('id'))->values();
    $originales = old('asignados_originales', $asignados->pluck('id')->all());
    $originales = is_array($originales) ? $originales : $asignados->pluck('id')->all();
@endphp
<div class="mx-auto max-w-[1440px] space-y-6">
    <header>
        <a href="{{ route('categorias-tramites.index') }}" class="text-sm font-semibold text-neza-wine hover:underline">Volver a categorías</a>
        <h1 class="mt-2 text-3xl font-bold text-neza-ink">Gestionar trámites</h1>
        <p class="mt-2 text-sm text-neza-muted">Categoría: <strong class="text-neza-ink">{{ $categoria->nombre }}</strong></p>
        <p class="mt-1 text-sm text-neza-muted">Arrastra los trámites entre listas o utiliza los botones. El orden de la lista seleccionada será el orden público.</p>
        <p class="mt-1 text-sm text-neza-muted">Al agregar un trámite de otra categoría, se moverá a esta categoría al guardar.</p>
    </header>
    <noscript><p class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Activa JavaScript para organizar y guardar las listas.</p></noscript>
    <form method="POST" action="{{ route('categorias-tramites.tramites.update', $categoria) }}" data-listas-tramites class="space-y-5">
        @csrf @method('PUT')
        <input type="hidden" name="lista_enviada" value="1">
        @foreach ($originales as $id)<input type="hidden" name="asignados_originales[]" value="{{ $id }}">@endforeach
        @error('tramites')<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror
        @error('tramites.*')<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror
        @error('asignados_originales')<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror
        <div class="grid gap-5 lg:grid-cols-2">
            <section class="rounded-2xl border border-neza-line bg-white p-5 shadow-sm" aria-labelledby="disponibles-titulo">
                <h2 id="disponibles-titulo" class="text-lg font-bold text-neza-ink">Trámites disponibles</h2>
                <label for="buscar-tramites" class="mt-3 block text-sm font-semibold">Buscar por nombre</label>
                <input id="buscar-tramites" type="search" data-buscar-tramites placeholder="Escribe el nombre del trámite" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 text-sm focus:ring-2 focus:ring-neza-wine">
                <p class="mt-3 text-sm text-neza-muted" data-conteo-disponibles></p>
                <ul data-lista-disponibles class="mt-3 min-h-24 space-y-2 rounded-xl bg-neza-canvas p-3" aria-label="Trámites disponibles">
                    @foreach ($disponibles as $tramite)
                        @include('categorias-tramites.partials.tramite', ['seleccionado' => false])
                    @endforeach
                </ul>
                <p data-sin-resultados class="mt-3 hidden text-sm text-neza-muted">No hay trámites disponibles para esta búsqueda.</p>
            </section>
            <section class="rounded-2xl border border-neza-line bg-white p-5 shadow-sm" aria-labelledby="seleccionados-titulo">
                <h2 id="seleccionados-titulo" class="text-lg font-bold text-neza-ink">Trámites en esta categoría</h2>
                <p class="mt-2 text-sm text-neza-muted">Arrastra para cambiar el orden o usa los botones de subir y bajar.</p>
                <p class="mt-3 text-sm text-neza-muted" data-conteo-seleccionados></p>
                <ul data-lista-seleccionados class="mt-3 min-h-24 space-y-2 rounded-xl border border-dashed border-neza-line bg-neza-canvas p-3" aria-label="Trámites seleccionados">
                    @foreach ($seleccion as $tramite)
                        @include('categorias-tramites.partials.tramite', ['seleccionado' => true])
                    @endforeach
                </ul>
                <p data-sin-seleccion class="mt-3 text-sm text-neza-muted">Aún no has agregado trámites.</p>
            </section>
        </div>
        <p data-anuncio-listas class="sr-only" role="status" aria-live="polite"></p>
        <button type="submit" data-submit-lock data-guardar-listas disabled class="rounded-lg bg-neza-wine px-5 py-3 text-sm font-bold text-white disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Guardar trámites</button>
    </form>
</div>
@endsection
