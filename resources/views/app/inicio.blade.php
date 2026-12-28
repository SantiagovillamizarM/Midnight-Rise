@extends('layouts.app')

@php
    use App\Support\Modulos;

    $nombre = \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ') ?: auth()->user()->name;
@endphp

@section('title', 'Inicio')

@section('content')
    <header class="cabeza">
        <p class="eyebrow"><span class="pulso"></span><span id="hoy-fecha">Hoy</span></p>
        <h1 id="hoy-saludo" data-nombre="{{ $nombre }}">Hola, {{ $nombre }}</h1>
        <p class="sub" id="hoy-frase">Este es tu resumen del día.</p>
    </header>
    {{-- Saludo según la hora del celular/PC (no la del servidor). Va aquí para que no parpadee. --}}
    <script>
        (() => {
            const h = MRZona.ahora().getHours();
            const [saludo, frase] =
                h < 6 ? ['Buenas noches', 'Medianoche. El mejor momento para planear el mañana.'] :
                h < 12 ? ['Buenos días', 'Empieza fuerte: lo difícil primero.'] :
                h < 19 ? ['Buenas tardes', 'Sigue así, la tarde también cuenta.'] :
                         ['Buenas noches', 'Cierra el día: revisa lo pendiente y descansa.'];
            const t = document.getElementById('hoy-saludo');
            t.textContent = `${saludo}, ${t.dataset.nombre}`;
            document.getElementById('hoy-frase').textContent = frase;
            const f = MRZona.ahora().toLocaleDateString('es', { weekday: 'long', day: 'numeric', month: 'long' });
            const hora = MRZona.ahora().toLocaleTimeString('es', { hour: 'numeric', minute: '2-digit', hour12: true });
            document.getElementById('hoy-fecha').textContent = `${f} · ${hora}`;
        })();
    </script>

    <section class="resumen">
        {{-- Recordatorios: lo único que ya funciona --}}
        <a href="/app/recordatorios" class="tarjeta t-pendientes">
            <div class="t-cabeza">
                <span class="icono"><svg aria-hidden="true"><use href="#i-check"/></svg></span>
                <span class="t-titulo">Recordatorios</span>
                <svg class="t-ir" aria-hidden="true"><use href="#i-flecha"/></svg>
            </div>

            <p class="cifra">
                <strong>{{ $pendientes }}</strong>
                <span>{{ $pendientes === 1 ? 'pendiente' : 'pendientes' }}@if ($vencidos) · <em class="t-vencidos">{{ $vencidos }} {{ $vencidos === 1 ? 'vencido' : 'vencidos' }}</em>@endif @if ($hechas) · {{ $hechas }} {{ $hechas === 1 ? 'hecho' : 'hechos' }}@endif</span>
            </p>

            @if ($proximas->isEmpty())
                <p class="t-vacio">Nada pendiente. Agrega lo próximo que tengas que hacer.</p>
            @else
                <ul class="t-lista">
                    @foreach ($proximas as $tarea)
                        <li @class(['vencido' => $tarea->vencido()])>
                            {{ $tarea->title }}
                            @if ($tarea->cuando())<small>{{ $tarea->cuando() }}</small>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </a>

        {{-- Protocolo: llegará en la siguiente fase --}}
        <div class="tarjeta t-protocolo">
            <div class="t-cabeza">
                <span class="icono"><svg aria-hidden="true"><use href="#i-calendario"/></svg></span>
                <span class="t-titulo">Protocolo</span>
                <small class="pronto">Pronto</small>
            </div>
            <div class="anillo" aria-hidden="true"><span>90</span><small>días</small></div>
            <p class="t-vacio">Tu plan de 90 días: metas, racha y progreso de todos los módulos en un solo lugar.</p>
        </div>
    </section>

    <section>
        <h2 class="seccion">Tus módulos</h2>
        <div class="modulos">
            @foreach (Modulos::todos() as $slug => $m)
                @continue($slug === 'inicio')
                <a href="{{ Modulos::url($slug) }}" class="modulo">
                    <span class="icono"><svg aria-hidden="true"><use href="#i-{{ $m['icono'] }}"/></svg></span>
                    <strong>{{ $m['nombre'] }}</strong>
                    <small>{{ $m['descripcion'] }}</small>
                    @unless ($m['listo']) <span class="pronto">Pronto</span> @endunless
                </a>
            @endforeach
        </div>
    </section>
@endsection
