@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-3xl">
    <a href="{{ route('categorias-tramites.index') }}" class="text-sm font-semibold text-neza-wine hover:underline">Volver a categorías</a>
    <h1 class="mt-2 text-3xl font-bold text-neza-ink">Asignar categoría</h1>
    <p class="mt-2 text-sm text-neza-muted">{{ $tramite->nombre }}</p>
    <form method="POST" action="{{ route('categorias-tramites.asignacion.update', $tramite) }}" class="mt-6 space-y-5 rounded-2xl border border-neza-line bg-white p-6 shadow-sm">
        @csrf @method('PUT')
        <div><label for="categoria_tramite_id" class="block text-sm font-semibold">Categoría</label><select id="categoria_tramite_id" name="categoria_tramite_id" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 focus:ring-2 focus:ring-neza-wine"><option value="">Sin categoría</option>@foreach ($categorias as $categoria)<option value="{{ $categoria->id }}" @selected(old('categoria_tramite_id', $tramite->categoria_tramite_id) == $categoria->id)>{{ $categoria->nombre }}{{ $categoria->activa ? '' : ' (inactiva)' }}</option>@endforeach</select>
            @error('categoria_tramite_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <div><label for="orden_categoria" class="block text-sm font-semibold">Orden dentro de la categoría</label><input id="orden_categoria" name="orden_categoria" type="number" min="0" max="1000000" required value="{{ old('orden_categoria', $tramite->orden_categoria) }}" class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2 focus:ring-2 focus:ring-neza-wine">
            @error('orden_categoria')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <button type="submit" data-submit-lock class="rounded-lg bg-neza-wine px-5 py-3 text-sm font-bold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Guardar asignación</button>
    </form>
</div>
@endsection
