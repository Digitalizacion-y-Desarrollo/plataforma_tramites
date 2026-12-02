@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl">
    <a href="{{ route('categorias-tramites.index') }}" class="text-sm font-semibold text-neza-wine hover:underline">Volver a categorías</a>
    <h1 class="mt-2 text-3xl font-bold text-neza-ink">{{ $categoria->exists ? 'Editar categoría' : 'Crear categoría' }}</h1>
    <form method="POST" action="{{ $categoria->exists ? route('categorias-tramites.update', $categoria) : route('categorias-tramites.store') }}" class="mt-6 space-y-5 rounded-2xl border border-neza-line bg-white p-6 shadow-sm">
        @csrf
        @if ($categoria->exists) @method('PUT') @endif
        <div><label for="nombre" class="block text-sm font-semibold">Nombre</label><input id="nombre" name="nombre" required maxlength="200" value="{{ old('nombre', $categoria->nombre) }}" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 focus:ring-2 focus:ring-neza-wine">
            @error('nombre')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <div><label for="descripcion" class="block text-sm font-semibold">Descripción</label><textarea id="descripcion" name="descripcion" maxlength="2000" rows="3" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 focus:ring-2 focus:ring-neza-wine">{{ old('descripcion', $categoria->descripcion) }}</textarea>
            @error('descripcion')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <div><label for="orden" class="block text-sm font-semibold">Orden de aparición</label><input id="orden" name="orden" type="number" min="0" max="1000000" required value="{{ old('orden', $categoria->orden) }}" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 focus:ring-2 focus:ring-neza-wine">
            @error('orden')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <div><label for="activa" class="block text-sm font-semibold">Estado</label><select id="activa" name="activa" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 focus:ring-2 focus:ring-neza-wine"><option value="1" @selected((string) old('activa', (int) $categoria->activa) === '1')>Activa</option><option value="0" @selected((string) old('activa', (int) $categoria->activa) === '0')>Inactiva</option></select>
            @error('activa')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <button type="submit" data-submit-lock class="rounded-lg bg-neza-wine px-5 py-3 text-sm font-bold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Guardar categoría</button>
    </form>
</div>
@endsection
