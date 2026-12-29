@extends('layouts.publico')

@section('title', 'Gracias por responder')

@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    <div class="rounded-2xl border border-neza-line bg-white p-6 shadow-sm sm:p-10">
        <h1 class="text-3xl font-bold text-neza-wine">Gracias por compartir tu experiencia</h1>
        <p class="mt-4 text-neza-muted">Tus comentarios nos ayudan a mejorar nuestros servicios.</p>
        <a href="{{ route('portal.publico') }}" class="mt-6 inline-block text-neza-wine underline focus-visible:outline-2">Volver al portal</a>
    </div>
</div>
@endsection
