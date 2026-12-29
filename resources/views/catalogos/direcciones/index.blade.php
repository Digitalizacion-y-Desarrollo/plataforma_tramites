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
        <div class="rounded-xl border border-neza-line bg-white shadow-sm">
            <form method="GET" action="{{ route('catalogo-direcciones.index') }}" class="flex flex-wrap items-end gap-3 border-b border-neza-line p-5">
                <div class="min-w-0 flex-1 basis-64">
                    <label for="buscar" class="block text-sm font-semibold text-neza-ink">Buscar direcciones</label>
                    <input id="buscar" name="buscar" type="search" value="{{ $busqueda }}" maxlength="100" placeholder="Oficina, titular, domicilio o contacto" class="mt-1 w-full rounded-lg border border-neza-line px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-neza-wine">
                    @error('buscar') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="por_pagina" class="block text-sm font-semibold text-neza-ink">Por p?gina</label>
                    <select id="por_pagina" name="por_pagina" class="mt-1 rounded-lg border border-neza-line px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-neza-wine">
                        @foreach ([10, 20, 50] as $cantidad)
                            <option value="{{ $cantidad }}" @selected((int) request('por_pagina', 20) === $cantidad)>{{ $cantidad }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="hidden" name="orden" value="{{ $orden }}">
                <input type="hidden" name="direccion" value="{{ $direccion }}">
                <button type="submit" class="rounded-lg bg-neza-wine px-4 py-2 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Buscar</button>
                <a href="{{ route('catalogo-direcciones.index') }}" class="rounded-lg border border-neza-line px-4 py-2 text-sm font-semibold text-neza-ink hover:bg-neza-canvas">Limpiar</a>
            </form>
            <p class="px-5 py-3 text-sm text-neza-muted" role="status">{{ $direcciones->total() }} direcciones encontradas</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left text-sm">
                    <thead class="border-y border-neza-line bg-neza-canvas text-neza-ink">
                        <tr>
                            @foreach (['nombre_oficina' => 'Oficina', 'titular' => 'Titular', 'domicilio' => 'Domicilio', 'colonia' => 'Colonia'] as $columna => $etiqueta)
                                <th scope="col" class="px-5 py-3" @if ($orden === $columna) aria-sort="{{ $direccion === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    <a class="font-semibold text-neza-wine hover:underline focus-visible:outline-2 focus-visible:outline-neza-wine" href="{{ route('catalogo-direcciones.index', array_merge(request()->only('buscar', 'por_pagina'), ['orden' => $columna, 'direccion' => $orden === $columna && $direccion === 'asc' ? 'desc' : 'asc'])) }}">{{ $etiqueta }} <span class="sr-only">Ordenar por {{ $etiqueta }}</span>@if ($orden === $columna) <span class="text-xs">({{ $direccion === 'asc' ? 'ascendente' : 'descendente' }})</span>@endif</a>
                                </th>
                            @endforeach
                            <th scope="col" class="px-5 py-3">Atenci?n</th>
                            <th scope="col" class="px-5 py-3">Contacto</th>
                            <th scope="col" class="px-5 py-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neza-line text-neza-muted">
                        @forelse ($direcciones as $registro)
                            <tr>
                                <th scope="row" class="px-5 py-4 font-semibold text-neza-ink">{{ $registro->nombre_oficina }}</th>
                                <td class="px-5 py-4">{{ $registro->titular }}</td>
                                <td class="px-5 py-4">{{ $registro->domicilio }} @if ($registro->numero) {{ $registro->numero }} @endif</td>
                                <td class="px-5 py-4">{{ $registro->colonia }} @if ($registro->cp) <span class="block">CP {{ $registro->cp }}</span> @endif</td>
                                <td class="px-5 py-4">{{ $registro->dias_atencion }} <span class="block">{{ $registro->horario_atencion }}</span></td>
                                <td class="px-5 py-4">{{ $registro->telefono }} <span class="block break-all">{{ $registro->correo_electronico }}</span></td>
                                <td class="px-5 py-4"><div class="flex items-center gap-2">
                                    <a href="{{ route('catalogo-direcciones.edit', $registro) }}" class="rounded-lg border border-neza-line px-3 py-2 font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Editar</a>
                                    <form action="{{ route('catalogo-direcciones.destroy', $registro) }}" method="POST" data-confirm-delete data-confirm-title="?Eliminar direcci?n?" data-confirm-text="La oficina se eliminar? del cat?logo." data-confirm-button="S?, eliminar">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-rose-200 px-3 py-2 font-semibold text-rose-700 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700">Eliminar</button>
                                    </form>
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-10 text-center"><p class="font-semibold text-neza-ink">{{ $busqueda !== '' ? 'No se encontraron direcciones' : 'A?n no hay direcciones' }}</p><p class="mt-1 text-neza-muted">{{ $busqueda !== '' ? 'Prueba con otra b?squeda.' : 'Agrega una oficina para comenzar.' }}</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        {{ $direcciones->links() }}
    </div>
@endsection
