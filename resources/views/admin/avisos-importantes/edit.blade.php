@extends('layouts.app')

@section('title', 'Avisos importantes')

@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <header>
            <p class="text-sm font-semibold text-neza-wine">Configuración</p>
            <h1 class="mt-1 text-3xl font-bold tracking-tight text-neza-ink">Avisos importantes</h1>
            <p class="mt-2 text-sm text-neza-muted">Configura el mensaje que aparece en la franja superior del portal ciudadano.</p>
        </header>
        <form method="POST" action="{{ route('avisos-importantes.update') }}" class="space-y-5 rounded-2xl border border-neza-line bg-white p-6 shadow-sm">
            @csrf
            @method('PUT')
            <div>
                <label for="aviso_importante" class="block text-sm font-semibold text-neza-ink">Mensaje del aviso</label>
                <textarea id="aviso_importante" name="aviso_importante" rows="4" maxlength="500" aria-describedby="aviso-ayuda" @error('aviso_importante') aria-invalid="true" @enderror class="mt-2 w-full rounded-lg border border-neza-line px-3 py-2.5 text-sm text-neza-ink focus:border-neza-wine focus:outline-none focus:ring-2 focus:ring-neza-wine-soft @error('aviso_importante') border-rose-600 @enderror">{{ old('aviso_importante', $configuracion->aviso_importante) }}</textarea>
                <p id="aviso-ayuda" class="mt-2 text-xs text-neza-muted">Máximo 500 caracteres. Deja el campo vacío para ocultar el aviso.</p>
                @error('aviso_importante')<p class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>
            <button type="submit" data-submit-lock class="inline-flex min-h-11 items-center justify-center rounded-lg bg-neza-wine px-5 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Guardar aviso</button>
        </form>
    </div>
@endsection
