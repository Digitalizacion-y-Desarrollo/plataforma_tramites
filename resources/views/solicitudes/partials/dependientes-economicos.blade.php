@php
    $tipos = ['CONYUGE' => 'Cónyuge', 'MENOR' => 'Hijo/a menor de edad', 'MAYOR' => 'Hijo/a mayor de edad'];
    $documentos = [
        'acta_nacimiento' => 'Acta de nacimiento', 'identificacion' => 'Identificación vigente',
        'comprobante_domicilio' => 'Comprobante de domicilio', 'acta_matrimonio' => 'Acta de matrimonio',
        'documentacion_padre' => 'Documentación de padre', 'documentacion_madre' => 'Documentación de madre',
        'documentacion_testigo' => 'Documentación de testigo', 'credencial_testigo_1' => 'Identificación del testigo 1',
        'comprobante_testigo_1' => 'Comprobante de domicilio del testigo 1', 'credencial_testigo_2' => 'Identificación del testigo 2',
        'comprobante_testigo_2' => 'Comprobante de domicilio del testigo 2',
    ];
@endphp
<div class="mt-3 space-y-4">
    @forelse ((array) $respuesta->valor_original as $indice => $dependiente)
        @php($nombre = collect([$dependiente['nombres'] ?? null, $dependiente['apellido_paterno'] ?? null, $dependiente['apellido_materno'] ?? null])->filter()->join(' '))
        <article class="overflow-hidden rounded-lg border border-neza-line bg-white">
            <header class="flex flex-wrap items-center justify-between gap-2 border-b border-neza-line bg-neza-wine-soft px-4 py-3">
                <div><p class="text-xs font-bold uppercase tracking-wide text-neza-wine">Dependiente {{ $indice + 1 }}</p><h4 class="mt-1 text-sm font-bold text-neza-ink">{{ $nombre ?: 'Sin nombre registrado' }}</h4></div>
                <span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-neza-wine">{{ $tipos[$dependiente['tipo'] ?? ''] ?? 'Parentesco no indicado' }}</span>
            </header>
            <div class="space-y-4 p-4">
                <dl class="grid gap-3 sm:grid-cols-2"><div><dt class="text-xs font-bold uppercase tracking-wide text-neza-muted">Fecha de nacimiento</dt><dd class="mt-1 text-sm font-medium text-neza-ink">{{ filled($dependiente['fecha_nacimiento'] ?? null) ? \Illuminate\Support\Carbon::parse($dependiente['fecha_nacimiento'])->format('d/m/Y') : 'No registrada' }}</dd></div>@if(($dependiente['tipo'] ?? null) === 'MAYOR')<div><dt class="text-xs font-bold uppercase tracking-wide text-neza-muted">Testigo 1</dt><dd class="mt-1 text-sm font-medium text-neza-ink">{{ $dependiente['testigo_1_nombre'] ?? 'No registrado' }}</dd></div><div class="sm:col-span-2"><dt class="text-xs font-bold uppercase tracking-wide text-neza-muted">Testigo 2</dt><dd class="mt-1 text-sm font-medium text-neza-ink">{{ $dependiente['testigo_2_nombre'] ?? 'No registrado' }}</dd></div>@endif</dl>
            </div>
        </article>
    @empty
        <p class="text-sm text-neza-muted">No se registraron dependientes.</p>
    @endforelse
</div>
