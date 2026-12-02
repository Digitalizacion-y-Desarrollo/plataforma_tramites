<li data-tramite-item data-nombre="{{ $tramite->nombre }}" draggable="true" class="rounded-xl border border-neza-line bg-white p-3 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0 flex-1">
            <p class="font-semibold text-neza-ink">{{ $tramite->nombre }}</p>
            <p class="mt-1 text-xs text-neza-muted">{{ $tramite->departamento_nombre_snapshot ?: 'Sin dependencia' }}</p>
            @if ($tramite->categoria && $tramite->categoria_tramite_id !== $categoria->id)
                <p class="mt-1 text-xs text-neza-muted">Actualmente en: {{ $tramite->categoria->nombre }}</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-subir class="rounded-lg border border-neza-line px-2 py-1 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-neza-wine {{ $seleccionado ? '' : 'hidden' }}" aria-label="Subir {{ $tramite->nombre }}">Subir</button>
            <button type="button" data-bajar class="rounded-lg border border-neza-line px-2 py-1 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-neza-wine {{ $seleccionado ? '' : 'hidden' }}" aria-label="Bajar {{ $tramite->nombre }}">Bajar</button>
            <button type="button" data-mover class="rounded-lg border border-neza-wine px-3 py-1 text-sm font-semibold text-neza-wine hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-neza-wine" aria-label="{{ $seleccionado ? 'Quitar' : 'Agregar' }} {{ $tramite->nombre }}">{{ $seleccionado ? 'Quitar' : 'Agregar' }}</button>
        </div>
    </div>
    <input type="hidden" data-tramite-id value="{{ $tramite->id }}" @if ($seleccionado) name="tramites[]" @endif>
</li>
