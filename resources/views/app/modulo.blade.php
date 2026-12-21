@extends('layouts.app')

{{-- Módulo que aún no existe: qué será y qué traerá --}}
@section('title', $modulo['nombre'])

@section('content')
    <section class="construccion">
        <div class="orbita" aria-hidden="true">
            <span class="orbita-anillo"></span>
            <span class="icono"><svg><use href="#i-{{ $modulo['icono'] }}"/></svg></span>
        </div>

        <p class="eyebrow"><span class="pulso"></span>En construcción</p>
        <h1>{{ $modulo['nombre'] }}</h1>
        <p class="sub">{{ $modulo['descripcion'] }} Este módulo está en camino.</p>

        <div class="tarjeta planes">
            <p class="t-titulo">Lo que traerá</p>
            <ul>
                @foreach ($modulo['planes'] as $plan)
                    <li>{{ $plan }}</li>
                @endforeach
            </ul>
        </div>

        <a href="/app" class="boton">
            <svg aria-hidden="true"><use href="#i-volver"/></svg>
            Volver al inicio
        </a>
    </section>
@endsection
