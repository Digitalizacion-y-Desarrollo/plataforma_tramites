@extends('layouts.publico')

@section('title', 'Encuesta de satisfacción')

@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    <div class="rounded-2xl border border-neza-line bg-white p-6 shadow-sm sm:p-10">
        <h1 class="text-3xl font-bold text-neza-wine">Encuesta de satisfacción</h1>
        <p class="mt-4 text-neza-muted">Queremos conocer tu experiencia para mejorar nuestros servicios. Responder es voluntario. Tus respuestas estarán vinculadas a tu solicitud y no son anónimas.</p>
        <p class="mt-2 text-sm"><a class="text-neza-wine underline focus-visible:outline-2" href="{{ route('portal.aviso-privacidad') }}">Consultar aviso de privacidad</a></p>

        <form method="POST" action="{{ route('encuestas.store', $token) }}" data-encuesta-form class="mt-8 space-y-6">
            @csrf
            @foreach (['satisfaccion_general', 'claridad_requisitos', 'facilidad_solicitud', 'tiempo_atencion', 'claridad_seguimiento'] as $campo)
                <div>
                    <label for="{{ $campo }}" class="block font-semibold">{{ $preguntas[$campo] }} <span aria-hidden="true">*</span></label>
                    <select id="{{ $campo }}" name="{{ $campo }}" required class="mt-2 w-full rounded-lg border border-neza-line bg-white p-3 focus-visible:outline-2 focus-visible:outline-neza-wine">
                        <option value="">Selecciona una opción</option>
                        @foreach ([1 => 'Muy insatisfecho/a', 2 => 'Insatisfecho/a', 3 => 'Neutral', 4 => 'Satisfecho/a', 5 => 'Muy satisfecho/a'] as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected(old($campo) == (string) $valor)>{{ $valor }} — {{ $etiqueta }}</option>
                        @endforeach
                        @if (in_array($campo, ['tiempo_atencion', 'claridad_seguimiento']))
                            <option value="NO_APLICA" @selected(old($campo) === 'NO_APLICA')>No aplica</option>
                        @endif
                    </select>
                    @error($campo)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach

            @foreach (['claridad_pago' => $tienePago, 'claridad_correccion' => $tieneCorreccion] as $campo => $mostrar)
                @if ($mostrar)
                    <div>
                        <label for="{{ $campo }}" class="block font-semibold">{{ $preguntas[$campo] }} <span aria-hidden="true">*</span></label>
                        <select id="{{ $campo }}" name="{{ $campo }}" required class="mt-2 w-full rounded-lg border border-neza-line bg-white p-3 focus-visible:outline-2 focus-visible:outline-neza-wine">
                            <option value="">Selecciona una opción</option>
                            @foreach ([1 => 'Muy insatisfecho/a', 2 => 'Insatisfecho/a', 3 => 'Neutral', 4 => 'Satisfecho/a', 5 => 'Muy satisfecho/a', 'NO_APLICA' => 'No aplica'] as $valor => $etiqueta)
                                <option value="{{ $valor }}" @selected((string) old($campo) === (string) $valor)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        @error($campo)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endif
            @endforeach

            <div>
                <label for="problema" class="block font-semibold">{{ $preguntas['problema'] }} *</label>
                <select id="problema" name="problema" required class="mt-2 w-full rounded-lg border border-neza-line bg-white p-3 focus-visible:outline-2 focus-visible:outline-neza-wine">
                    <option value="">Selecciona una opción</option>
                    <option value="SI" @selected(old('problema') === 'SI')>Sí</option>
                    <option value="NO" @selected(old('problema') === 'NO')>No</option>
                </select>
                @error('problema')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div data-encuesta-problema>
                <label for="tipo_problema" class="block font-semibold">Si respondiste sí: {{ $preguntas['tipo_problema'] }}</label>
                <select id="tipo_problema" name="tipo_problema" class="mt-2 w-full rounded-lg border border-neza-line bg-white p-3 focus-visible:outline-2 focus-visible:outline-neza-wine">
                    <option value="">Selecciona una opción</option>
                    @foreach (['REQUISITOS' => 'Requisitos', 'LLENADO' => 'Llenado', 'DOCUMENTOS' => 'Carga de documentos', 'PAGO' => 'Pago', 'SEGUIMIENTO' => 'Seguimiento', 'OTRO' => 'Otro'] as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(old('tipo_problema') === $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
                @error('tipo_problema')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            @foreach (['otro_problema' => 'Si seleccionaste otro: ', 'mejoras' => ''] as $campo => $prefijo)
                <div @if ($campo === 'otro_problema') data-encuesta-otro @endif>
                    <label for="{{ $campo }}" class="block font-semibold">{{ $prefijo }}{{ $preguntas[$campo] }} <span class="font-normal text-neza-muted">(opcional)</span></label>
                    <textarea id="{{ $campo }}" name="{{ $campo }}" rows="3" maxlength="2000" class="mt-2 w-full rounded-lg border border-neza-line p-3 focus-visible:outline-2 focus-visible:outline-neza-wine">{{ old($campo) }}</textarea>
                    @error($campo)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <p class="text-sm text-neza-muted">* Campo obligatorio</p>
            <button type="submit" class="rounded-lg bg-neza-wine px-6 py-3 font-semibold text-white hover:bg-neza-wine-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine disabled:opacity-60">Enviar encuesta</button>
        </form>
    </div>
</div>
@endsection
