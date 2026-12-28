<section class="rounded-lg border border-neza-line p-4" data-direccion-atencion>
    <h3 class="text-sm font-semibold text-neza-ink">Dirección de atención <span class="font-normal text-neza-muted">(opcional)</span></h3>
    <label for="{{ $modo }}-direccion" class="mt-4 block text-sm font-semibold text-neza-ink">Oficina</label>
    <select id="{{ $modo }}-direccion" name="direccion_id" data-direccion-select class="mt-2 w-full rounded-lg border border-neza-line bg-white px-3 py-2.5 text-sm text-neza-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine @if (old('_modal') === $modo && $errors->has('direccion_id')) border-rose-600 @endif">
        <option value="">Sin dirección de atención</option>
        @foreach ($direcciones as $direccion)
            <option value="{{ $direccion->id }}" data-direccion="{{ json_encode($direccion->only(['nombre_oficina', 'titular', 'dias_atencion', 'horario_atencion', 'domicilio', 'numero', 'colonia', 'cp', 'telefono', 'correo_electronico']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) }}" @selected(old('_modal') === $modo && old('direccion_id') === $direccion->id)>{{ $direccion->nombre_oficina ?: 'Oficina sin nombre' }}</option>
        @endforeach
    </select>
    @if (old('_modal') === $modo) @error('direccion_id')<p class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror @endif
    <div data-direccion-detalles class="mt-4 hidden grid gap-4 sm:grid-cols-2">
        @foreach (['nombre_oficina' => 'Nombre de la oficina', 'titular' => 'Titular', 'dias_atencion' => 'Días de atención', 'horario_atencion' => 'Horario de atención', 'domicilio' => 'Calle', 'numero' => 'Número', 'colonia' => 'Colonia', 'cp' => 'Código postal', 'telefono' => 'Teléfono', 'correo_electronico' => 'Correo electrónico'] as $campo => $etiqueta)
            <div><label for="{{ $modo }}-direccion-{{ $campo }}" class="block text-sm font-semibold text-neza-ink">{{ $etiqueta }}</label><input id="{{ $modo }}-direccion-{{ $campo }}" data-direccion-campo="{{ $campo }}" type="text" disabled class="mt-2 w-full cursor-not-allowed rounded-lg border border-neza-line bg-neza-canvas px-3 py-2.5 text-sm text-neza-muted"></div>
        @endforeach
    </div>
</section>
