@extends('layouts.publico')

@section('title', $tramite?->nombre ?? 'Trámite no disponible')

@php
    $direccionMapa = $tramite?->direccion;
    $mostrarMapa = $direccionMapa && is_numeric($direccionMapa->latitud) && is_numeric($direccionMapa->longitud)
        && (float) $direccionMapa->latitud >= -90 && (float) $direccionMapa->latitud <= 90
        && (float) $direccionMapa->longitud >= -180 && (float) $direccionMapa->longitud <= 180;
@endphp

@section('content')
    @if (! $tramite)
        <section class="bg-neza-canvas px-4 py-20"><div class="mx-auto max-w-xl rounded-2xl border border-neza-line bg-white p-8 text-center"><h1 class="text-2xl font-bold">Trámite no disponible</h1><p class="mt-3 text-sm text-neza-muted">La información del trámite todavía no está disponible.</p></div></section>
    @else
        @php
            $modalidades = collect($tramite->modalidades ?? [])->filter()->map(fn ($valor) => $valor === 'EN_LINEA' ? 'En línea' : 'Presencial');
            $datosResumen = collect(['Duración' => $tramite->duracion, 'Costo' => $tramite->costo_texto, 'Tiempo estimado' => $tramite->tiempo_estimado])->filter(fn ($valor) => filled($valor));
            $requisitosGuardados = collect($tramite->requisitos ?? []);
            $requisitos = $requisitosGuardados->isNotEmpty() && is_string($requisitosGuardados->first())
                ? collect([['titulo' => 'Requisitos generales', 'requisitos' => $requisitosGuardados->filter(fn ($requisito) => filled($requisito))->values()->all()]])
                : $requisitosGuardados
                    ->filter(fn ($seccion) => is_array($seccion) && filled(data_get($seccion, 'titulo')))
                    ->map(fn ($seccion) => ['titulo' => data_get($seccion, 'titulo'), 'requisitos' => collect(data_get($seccion, 'requisitos', []))->filter(fn ($requisito) => filled($requisito))->values()->all()])
                    ->filter(fn ($seccion) => $seccion['requisitos'] !== [])
                    ->values();
            $proceso = collect($tramite->proceso ?? [])->filter(fn ($paso) => filled($paso));
            $preguntasFrecuentes = collect($tramite->preguntas_frecuentes ?? [])->filter(fn ($pregunta) => filled(data_get($pregunta, 'pregunta')) && filled(data_get($pregunta, 'respuesta')));
        @endphp
        <section class="border-b border-neza-line bg-white px-4 py-8 sm:px-6 lg:px-[72px]">
            <div class="mx-auto max-w-[1296px]">
                <nav class="text-xs text-neza-muted"><a href="{{ route('portal.publico') }}" class="font-bold text-neza-wine">Inicio</a><span class="mx-2">/</span><a href="{{ route('portal.tramites.index') }}">Trámites</a><span class="mx-2">/</span>{{ $tramite->nombre }}</nav>
                <h1 class="mt-6 text-3xl font-bold sm:text-[40px]">{{ $tramite->nombre }}</h1>
                @if (filled($tramite->descripcion))<p class="mt-2 max-w-3xl text-sm text-neza-muted">{{ $tramite->descripcion }}</p>@endif
                @if ($datosResumen->isNotEmpty())<div class="mt-6 grid gap-3 rounded-xl border border-neza-line bg-neza-canvas p-5 sm:grid-cols-3">@foreach ($datosResumen as $etiqueta => $valor)<div><p class="text-xs font-bold text-neza-muted">{{ $etiqueta }}</p><p class="mt-1 text-sm font-bold">{{ $valor }}</p></div>@endforeach</div>@endif
            </div>
        </section>
        <section class="bg-neza-canvas px-4 py-8 sm:px-6 lg:px-[72px]">
            <div class="mx-auto grid max-w-[1296px] gap-6 lg:grid-cols-[1fr_300px]">
                <div class="space-y-5">
                    @if ($requisitos->isNotEmpty())<article class="rounded-2xl border border-neza-line bg-white p-6"><h2 class="text-2xl font-bold">Requisitos</h2><div class="mt-5 space-y-6">@foreach ($requisitos as $seccion)<section><h3 class="text-base font-bold text-neza-ink">{{ $seccion['titulo'] }}</h3><ul class="mt-3 space-y-3 text-sm">@foreach ($seccion['requisitos'] as $requisito)<li class="flex gap-3"><svg class="mt-0.5 size-4 shrink-0 text-emerald-700" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>{{ $requisito }}</li>@endforeach</ul></section>@endforeach</div></article>@endif
                    @if ($proceso->isNotEmpty())<article class="rounded-2xl border border-neza-line bg-white p-6"><h2 class="text-2xl font-bold">Proceso</h2><ol class="mt-4 space-y-4">@foreach ($proceso as $paso)<li class="flex gap-3 text-sm"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-neza-wine text-xs font-bold text-white">{{ $loop->iteration }}</span>{{ $paso }}</li>@endforeach</ol></article>@endif
                    @if ($preguntasFrecuentes->isNotEmpty())<article class="rounded-2xl border border-neza-line bg-white p-6"><h2 class="text-2xl font-bold">Preguntas frecuentes</h2><div class="mt-4 space-y-2">@foreach ($preguntasFrecuentes as $pregunta)<details class="rounded-xl border border-neza-line px-4 py-3"><summary class="cursor-pointer text-sm font-bold">{{ data_get($pregunta, 'pregunta') }}</summary><p class="mt-3 border-t border-neza-line pt-3 text-sm text-neza-muted">{{ data_get($pregunta, 'respuesta') }}</p></details>@endforeach</div></article>@endif
                </div>
                @if ($modalidades->isNotEmpty() || $formularioVersion || $tramite->direccion)
                    <aside class="space-y-5">
                        @if ($modalidades->isNotEmpty() || $formularioVersion)
                            <section class="rounded-2xl border border-neza-line bg-white p-5">
                                @if ($modalidades->isNotEmpty())<h2 class="text-lg font-bold">Modalidad</h2><p class="mt-2 text-sm text-neza-muted">{{ $modalidades->join(' y ') }}</p>@endif
                                @if ($formularioVersion)<a href="{{ route('portal.tramites.iniciar', $tramite) }}" @class(['flex h-12 items-center justify-center rounded-xl bg-neza-wine text-sm font-bold text-white hover:bg-[#4c0f26]', 'mt-5' => $modalidades->isNotEmpty()])>Iniciar trámite</a>@endif
                            </section>
                        @endif
                        @if ($tramite->direccion)
                            @php
                                $direccion = $tramite->direccion;
                                $calleNumero = collect([$direccion->domicilio, $direccion->numero])->filter(fn ($valor) => filled($valor))->join(' ');
                                $domicilioCompleto = collect([$calleNumero, filled($direccion->colonia) ? 'Col. '.$direccion->colonia : null, filled($direccion->cp) ? 'C.P. '.$direccion->cp : null])->filter(fn ($valor) => filled($valor))->join(', ');
                            @endphp
                            <section class="rounded-2xl border border-neza-line bg-white p-5" aria-labelledby="horarios-lugares-atencion">
                                <h2 id="horarios-lugares-atencion" class="text-lg font-bold text-neza-wine">Horarios y lugares de atención</h2>
                                <p class="mt-2 text-sm text-neza-muted">Confirma que la oficina atienda tu trámite antes de acudir.</p>
                                <div class="mt-4 border-l-2 border-amber-600 bg-amber-50 p-4 text-sm leading-relaxed text-neza-ink">
                                    <h3 class="font-bold text-neza-wine">{{ $direccion->nombre_oficina ?: 'Oficina de atención' }}</h3>
                                    <dl class="mt-3 divide-y divide-neza-line">
                                        @if (filled($domicilioCompleto))<div class="py-2"><dt class="inline font-bold">Dirección:</dt> <dd class="inline break-words">{{ $domicilioCompleto }}</dd></div>@endif
                                        @if (filled($direccion->dias_atencion))<div class="py-2"><dt class="inline font-bold">Días de atención:</dt> <dd class="inline">{{ $direccion->dias_atencion }}</dd></div>@endif
                                        @if (filled($direccion->horario_atencion))<div class="py-2"><dt class="inline font-bold">Horario:</dt> <dd class="inline">{{ $direccion->horario_atencion }}</dd></div>@endif
                                    </dl>
                                    @if (filled($direccion->titular) || filled($direccion->telefono) || filled($direccion->correo_electronico))
                                        <h4 class="mt-3 font-bold text-neza-wine">Datos de contacto</h4>
                                        <dl class="mt-1 space-y-1">
                                            @if (filled($direccion->titular))<div><dt class="inline font-bold">Responsable:</dt> <dd class="inline break-words">{{ $direccion->titular }}</dd></div>@endif
                                            @if (filled($direccion->telefono))<div><dt class="inline font-bold">Teléfono:</dt> <dd class="inline break-words">{{ $direccion->telefono }}</dd></div>@endif
                                            @if (filled($direccion->correo_electronico))<div><dt class="inline font-bold">Correo electrónico:</dt> <dd class="inline break-words">{{ $direccion->correo_electronico }}</dd></div>@endif
                                        </dl>
                                    @endif
                                </div>
                            </section>
                            @if ($mostrarMapa)
                                <section class="rounded-2xl border border-neza-line bg-white p-5" aria-labelledby="ubicacion-oficina">
                                    <h2 id="ubicacion-oficina" class="text-lg font-bold text-neza-ink">Ubicación de la oficina</h2>
                                    <iframe src="https://maps.google.com/maps?q={{ $direccion->latitud }},{{ $direccion->longitud }}&amp;z=16&amp;output=embed" title="Mapa de ubicación de {{ $direccion->nombre_oficina ?: 'la oficina de atención' }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" class="mt-4 h-64 w-full rounded-lg border border-neza-line"></iframe>
                                    <a href="https://www.google.com/maps/search/?api=1&amp;query={{ $direccion->latitud }},{{ $direccion->longitud }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-block text-sm font-semibold text-neza-wine underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Ver ubicación en Google Maps <span class="sr-only">(abre en una pestaña nueva)</span></a>
                                </section>
                            @endif
                        @endif
                    </aside>
                @endif
            </div>
        </section>
    @endif
@endsection
