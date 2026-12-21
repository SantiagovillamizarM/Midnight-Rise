@php
    use App\Support\Modulos;

    $usuario = auth()->user();
    $modulos = Modulos::todos();
    $actual = $actual ?? 'inicio';
    $abajo = array_filter($modulos, fn ($m) => $m['movil']);
    $enMas = array_filter($modulos, fn ($m) => ! $m['movil']);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    @include('partials.solo-instalada')
    @include('partials.pwa-head', ['themeColor' => '#000000'])
    <title>@yield('title') — {{ \App\Support\Pwa::nombre() }}</title>
    <meta name="mr-usuario" content="{{ $usuario->id }}">
    <link rel="stylesheet" href="@v('/css/app.css')">
    @stack('styles')
    {{-- Zona horaria del dispositivo, para que "hoy" sea tu hoy y no el del servidor --}}
    <script>document.cookie = 'tz=' + encodeURIComponent(Intl.DateTimeFormat().resolvedOptions().timeZone) + ';path=/;max-age=31536000;samesite=lax';</script>
</head>
<body class="mr">
    @include('partials.app-iconos')

    {{-- ===== Barra lateral (PC) ===== --}}
    <nav class="lado" aria-label="Módulos">
        <a href="/app" class="marca">
            @include('partials.app-luna')
            <span>{{ config('app.name') }}</span>
        </a>

        @foreach (Modulos::GRUPOS as $grupo => $titulo)
            <p class="lado-grupo">{{ $titulo }}</p>
            <ul class="lado-lista">
                @foreach ($modulos as $slug => $m)
                    @continue($m['grupo'] !== $grupo)
                    <li>
                        <a href="{{ Modulos::url($slug) }}" class="lado-link" @if ($slug === $actual) aria-current="page" @endif>
                            <svg aria-hidden="true"><use href="#i-{{ $m['icono'] }}"/></svg>
                            <span>{{ $m['nombre'] }}</span>
                            @unless ($m['listo']) <small class="pronto">Pronto</small> @endunless
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach

        <button type="button" class="cuenta" popovertarget="menu-cuenta">
            @include('partials.app-avatar')
            <span class="cuenta-txt">
                <strong>{{ $usuario->name }}</strong>
                <small>{{ $usuario->email }}</small>
            </span>
            <svg class="cuenta-mas" aria-hidden="true"><use href="#i-mas"/></svg>
        </button>
    </nav>

    {{-- ===== Barra de arriba (celular) ===== --}}
    <header class="arriba">
        <a href="/app" class="marca">
            @include('partials.app-luna')
            <span>{{ config('app.name') }}</span>
        </a>
        <button type="button" class="arriba-avatar" popovertarget="menu-cuenta" aria-label="Tu cuenta">
            @include('partials.app-avatar')
        </button>
    </header>

    <main class="contenido" id="contenido">
        @yield('content')
    </main>

    {{-- ===== Barra de abajo (celular) ===== --}}
    <nav class="abajo" aria-label="Módulos">
        @foreach ($abajo as $slug => $m)
            <a href="{{ Modulos::url($slug) }}" @if ($slug === $actual) aria-current="page" @endif>
                <svg aria-hidden="true"><use href="#i-{{ $m['icono'] }}"/></svg>
                <span>{{ $m['nombre'] }}</span>
            </a>
        @endforeach
        <button type="button" popovertarget="hoja-mas" @if (isset($enMas[$actual])) aria-current="page" @endif>
            <svg aria-hidden="true"><use href="#i-mas"/></svg>
            <span>Más</span>
        </button>
    </nav>

    {{-- "Más": el resto de módulos (celular) --}}
    <div id="hoja-mas" class="hoja" popover>
        <div class="hoja-cabeza">
            <p>Más módulos</p>
            <button type="button" popovertarget="hoja-mas" popovertargetaction="hide" aria-label="Cerrar">
                <svg aria-hidden="true"><use href="#i-cerrar"/></svg>
            </button>
        </div>
        <div class="hoja-grid">
            @foreach ($enMas as $slug => $m)
                <a href="{{ Modulos::url($slug) }}" class="hoja-item" @if ($slug === $actual) aria-current="page" @endif>
                    <span class="icono"><svg aria-hidden="true"><use href="#i-{{ $m['icono'] }}"/></svg></span>
                    <strong>{{ $m['nombre'] }}</strong>
                    <small>{{ $m['descripcion'] }}</small>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Menú de la cuenta --}}
    <div id="menu-cuenta" class="menu" popover>
        <div class="menu-yo">
            @include('partials.app-avatar')
            <span>
                <strong>{{ $usuario->name }}</strong>
                <small>{{ $usuario->email }}</small>
            </span>
        </div>
        <form method="POST" action="/app/salir">
            @csrf
            <button type="submit" class="menu-item">
                <svg aria-hidden="true"><use href="#i-salir"/></svg>
                Cerrar sesión
            </button>
        </form>
    </div>

    {{-- Sube al servidor lo que se anotó en el gym sin señal (desde cualquier pantalla) --}}
    <script src="@v('/js/gym-sync.js')"></script>
    @stack('scripts')
</body>
</html>
