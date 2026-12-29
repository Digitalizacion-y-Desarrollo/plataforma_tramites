<fieldset class="rounded-lg border border-neza-line p-4">
    <legend class="px-1 text-sm font-semibold text-neza-ink">Oficinas de atención (opcional)</legend>
    <p class="mb-3 text-sm text-neza-muted">Selecciona las oficinas donde se atiende este trámite.</p>
    <input type="hidden" name="direcciones_enviadas" value="1">
    <div class="max-h-56 space-y-2 overflow-y-auto">
        @forelse ($direcciones as $direccion)
            <label class="flex items-start gap-2 text-sm text-neza-ink"><input type="checkbox" name="direcciones_ids[]" value="{{ $direccion->id }}" @checked(old('_modal') === $modo && in_array($direccion->id, old('direcciones_ids', []))) class="mt-1 rounded border-neza-line text-neza-wine focus:ring-neza-wine">{{ $direccion->nombre_oficina ?: 'Oficina sin nombre' }}</label>
        @empty
            <p class="text-sm text-neza-muted">No hay oficinas registradas.</p>
        @endforelse
    </div>
    @if (old('_modal') === $modo) @error('direcciones_ids')<p class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror @error('direcciones_ids.*')<p class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror @endif
</fieldset>
