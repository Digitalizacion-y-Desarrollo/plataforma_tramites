@extends('layouts.app')

@section('title', 'Configuración general')

@section('content')
    <div class="mx-auto max-w-3xl">
        <p class="text-sm font-semibold text-neza-wine">Configuración</p>
        <h1 class="mt-1 text-3xl font-bold text-neza-ink">Configuración general</h1>
        <section class="mt-6 rounded-2xl border border-neza-line bg-white p-6 shadow-sm">
            <h2 class="text-lg font-bold text-neza-ink">Origen de la ficha de pago</h2>
            <p class="mt-2 text-sm text-neza-muted">El origen de la ficha de pago se configura individualmente al crear o editar cada trámite. Las fichas ya emitidas conservan su historial.</p>
            <a href="{{ route('catalogo-tramites.index') }}" class="mt-5 inline-flex rounded-lg bg-neza-wine px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-neza-wine">Ir al catálogo de trámites</a>
        </section>
    </div>
@endsection
