@extends('layouts.app')

@section('content')
    <div class="mx-auto max-w-6xl space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-neza-wine">Catálogos</p>
                <h1 class="mt-1 text-3xl font-bold text-neza-ink">Catálogo de direcciones</h1>
                <p class="mt-2 text-sm text-neza-muted">Administra los datos de las oficinas y sus medios de contacto.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('catalogo-direcciones.importar.create') }}" class="inline-flex items-center gap-2 rounded-lg border border-neza-line bg-white px-4 py-2.5 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine"><svg class="size-5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4.5-4.5M12 15l-4.5-4.5M3.75 17.25v1.5A2.25 2.25 0 0 0 6 21h12a2.25 2.25 0 0 0 2.25-2.25v-1.5" /></svg>Importar</a>
                <a href="{{ route('catalogo-direcciones.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-neza-wine px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine"><svg class="size-5" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>Nueva dirección</a>
            </div>
        </div>
        <div class="overflow-hidden rounded-xl border border-neza-line bg-white shadow-sm">
            <div class="border-b border-neza-line px-5 py-4 text-sm font-semibold text-neza-ink">{{ $direcciones->total() }} direcciones registradas</div>
            <div class="divide-y divide-neza-line">
                @forelse ($direcciones as $direccion)
                    <article class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1 space-y-1 text-sm text-neza-muted">
                            <h2 class="text-base font-semibold text-neza-ink">{{ $direccion->nombre_oficina }}</h2>
                            <p><span class="font-semibold text-neza-ink">Titular:</span> {{ $direccion->titular }}</p>
                            <p><span class="font-semibold text-neza-ink">Atención:</span> {{ $direccion->dias_atencion }}, {{ $direccion->horario_atencion }}</p>
                            <p><span class="font-semibold text-neza-ink">Domicilio:</span> {{ $direccion->domicilio }}@if ($direccion->numero) {{ $direccion->numero }}@endif, {{ $direccion->colonia }}, CP {{ $direccion->cp }}</p>
                            <p class="break-words"><span class="font-semibold text-neza-ink">Contacto:</span> {{ $direccion->telefono }} · {{ $direccion->correo_electronico }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            <a href="{{ route('catalogo-direcciones.edit', $direccion) }}" class="rounded-lg border border-neza-line px-3 py-2 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Editar</a>
                            <form action="{{ route('catalogo-direcciones.destroy', $direccion) }}" method="POST" data-confirm-delete data-confirm-title="¿Eliminar dirección?" data-confirm-text="La oficina se eliminará del catálogo." data-confirm-button="Sí, eliminar">
                                @csrf @method('DELETE')
                                <button type="submit" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700">Eliminar</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <div class="p-10 text-center"><p class="font-semibold text-neza-ink">Aún no hay direcciones</p><p class="mt-1 text-sm text-neza-muted">Agrega una oficina para comenzar.</p></div>
                @endforelse
            </div>
        </div>
        {{ $direcciones->links() }}
    </div>
@endsection
