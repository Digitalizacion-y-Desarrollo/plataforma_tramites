@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-[1440px] space-y-6">
    <header>
        <a href="{{ route('catalogo-tramites.index') }}" class="text-sm font-semibold text-neza-wine hover:underline">Volver al catálogo</a>
        <h1 class="mt-2 text-3xl font-bold text-neza-ink">Categorías de trámites</h1>
        <p class="mt-2 text-sm text-neza-muted">Organiza los trámites para el catálogo ciudadano. Las categorías inactivas se muestran como Otros trámites.</p>
    </header>
    <section class="rounded-2xl border border-neza-line bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-bold">Categorías</h2>
            <a href="{{ route('categorias-tramites.create') }}" class="rounded-lg bg-neza-wine px-4 py-2 text-sm font-bold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Crear categoría</a>
        </div>
        <div class="mt-4 overflow-x-auto"><table class="w-full min-w-[600px] text-left text-sm">
            <thead class="bg-neza-canvas text-neza-muted"><tr><th class="p-3">Nombre</th><th class="p-3">Orden</th><th class="p-3">Estado</th><th class="p-3">Trámites</th><th class="p-3">Acción</th></tr></thead>
            <tbody class="divide-y divide-neza-line">
                @forelse ($categorias as $categoria)
                    <tr><td class="p-3 font-semibold">{{ $categoria->nombre }}</td><td class="p-3">{{ $categoria->orden }}</td><td class="p-3">{{ $categoria->activa ? 'Activa' : 'Inactiva' }}</td><td class="p-3">{{ $categoria->tramites_count }}</td><td class="p-3"><div class="flex flex-wrap gap-4"><a class="font-semibold text-neza-wine hover:underline" href="{{ route('categorias-tramites.tramites.edit', $categoria) }}">Gestionar trámites</a><a class="font-semibold text-neza-wine hover:underline" href="{{ route('categorias-tramites.edit', $categoria) }}">Editar</a></div></td></tr>
                @empty
                    <tr><td colspan="5" class="p-6 text-center text-neza-muted">Aún no hay categorías.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="mt-4">{{ $categorias->withQueryString()->links() }}</div>
    </section>
</div>
@endsection
