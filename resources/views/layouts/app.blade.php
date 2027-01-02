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
    {{-- Antes de pintar: marca que hay JS (animaciones de entrada sin saltos) y si la barra lateral quedó contraída --}}
    <script>document.documentElement.classList.add('js'); try { if (localStorage.getItem('mr-lado') === 'cerrado') document.documentElement.classList.add('lado-cerrado'); } catch (e) {}</script>
    <link rel="stylesheet" href="@v('/css/app.css')">
    <link rel="stylesheet" href="@v('/css/scroll.css')">
    <link rel="stylesheet" href="@v('/css/nox.css')">
    <link rel="stylesheet" href="@v('/css/escritura.css')">
    <link rel="stylesheet" href="@v('/css/validacion.css')">
    <link rel="stylesheet" href="@v('/css/despliegue.css')">
    <link rel="stylesheet" href="@v('/css/selectores.css')">
    <link rel="stylesheet" href="@v('/css/musica-mini.css')">
    <link rel="stylesheet" href="@v('/css/tarjeta.css')">
    <link rel="stylesheet" href="@v('/css/sin-red.css')">
    @stack('styles')
    {{-- Zona horaria del dispositivo, para que "hoy" sea tu hoy y no el del servidor --}}
    <script>document.cookie = 'tz=' + encodeURIComponent(Intl.DateTimeFormat().resolvedOptions().timeZone) + ';path=/;max-age=31536000;samesite=lax';</script>
    {{-- Con música sonando, cambia de pantalla sin recargar (los scripts con data-fijo siguen vivos). Antes que los demás --}}
    <script data-fijo src="@v('/js/navegar.js')"></script>
    {{-- Si eligió una zona en Ajustes, manda esa --}}
    <script data-fijo src="@v('/js/zona.js')" data-zona="{{ $usuario->timezone }}"></script>
    {{-- Todo funciona sin internet: envuelve fetch, así que va antes que los scripts de las pantallas --}}
    <script data-fijo src="@v('/js/sin-red-mundo.js')"></script>
    <script data-fijo src="@v('/js/sin-red.js')"></script>
</head>
<body class="mr">
    @include('partials.app-cielo')
    @include('partials.app-iconos')

    {{-- ===== Barra lateral (PC) ===== --}}
    <nav class="lado" aria-label="Módulos">
        <div class="lado-cabeza">
            <a href="/app" class="marca" title="{{ config('app.name') }}">
                @include('partials.app-luna')
                <span>{{ config('app.name') }}</span>
            </a>
            <button type="button" class="lado-plegar" id="lado-plegar" aria-label="Contraer la barra lateral" aria-expanded="true" title="Contraer la barra lateral">
                <svg aria-hidden="true"><use href="#i-panel"/></svg>
            </button>
        </div>

        @foreach (Modulos::GRUPOS as $grupo => $titulo)
            <p class="lado-grupo">{{ $titulo }}</p>
            <ul class="lado-lista">
                @foreach ($modulos as $slug => $m)
                    @continue($m['grupo'] !== $grupo)
                    <li>
                        <a href="{{ Modulos::url($slug) }}" class="lado-link" title="{{ $m['nombre'] }}" @if ($slug === $actual) aria-current="page" @endif>
                            <svg aria-hidden="true"><use href="#i-{{ $m['icono'] }}"/></svg>
                            <span>{{ $m['nombre'] }}</span>
                            @unless ($m['listo']) <small class="pronto">Pronto</small> @endunless
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach

        <button type="button" class="red-estado" data-red="" popovertarget="red-panel" aria-live="polite" inert><i></i><span></span></button>
        <button type="button" class="cuenta" popovertarget="menu-cuenta" title="Tu cuenta">
            @include('partials.app-avatar')
            <span class="cuenta-txt">
                <strong data-yo-nombre>{{ $usuario->name }}</strong>
                <small data-yo-sub>{{ \App\Support\Perfil::subtitulo($usuario) }}</small>
            </span>
            <svg class="cuenta-mas" aria-hidden="true"><use href="#i-mas"/></svg>
        </button>
    </nav>
    <script>
        (() => {
            const boton = document.getElementById('lado-plegar');
            const raiz = document.documentElement;
            const pintar = () => {
                const cerrado = raiz.classList.contains('lado-cerrado');
                const texto = cerrado ? 'Expandir la barra lateral' : 'Contraer la barra lateral';
                boton.setAttribute('aria-expanded', String(!cerrado));
                boton.setAttribute('aria-label', texto);
                boton.title = texto;
            };
            pintar();
            boton.addEventListener('click', () => {
                raiz.classList.toggle('lado-cerrado');
                try { localStorage.setItem('mr-lado', raiz.classList.contains('lado-cerrado') ? 'cerrado' : 'abierto'); } catch (e) {}
                pintar();
            });
        })();
    </script>

    {{-- ===== Barra de arriba (celular) ===== --}}
    <header class="arriba">
        <a href="/app" class="marca">
            @include('partials.app-luna')
            <span>{{ config('app.name') }}</span>
        </a>
        <button type="button" class="red-estado" data-red="" popovertarget="red-panel" inert><i></i><span></span></button>
        <button type="button" class="arriba-avatar" popovertarget="menu-cuenta" aria-label="Tu cuenta">
            @include('partials.app-avatar')
        </button>
    </header>

    <main class="contenido" id="contenido">
        @yield('content')
        {{-- Tutorial de Nox de este módulo (lo pinta guia.js) --}}
        @if (\App\Support\Tutoriales::enPantalla($actual ?? null, request()->path()))
            <script type="application/json" id="datos-guia">@json(\App\Support\Tutoriales::de($usuario, $actual))</script>
        @endif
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

    {{-- Sin conexión: qué falta por subir (lo llena sin-red.js) --}}
    <div id="red-panel" class="menu red-panel" popover>
        <strong data-red-titulo></strong>
        <p data-red-texto></p>
        <ul data-red-lista></ul>
        <button type="button" class="menu-item" data-red-reintentar hidden>Intentar subirlos ahora</button>
        <button type="button" class="menu-item" data-red-olvidar hidden>Entendido</button>
    </div>

    {{-- Menú de la cuenta --}}
    <div id="menu-cuenta" class="menu" popover>
        <a href="/app/perfil" class="menu-tarjeta" aria-label="Ver tu perfil">@include('partials.perfil.tarjeta', ['t' => \App\Support\Perfil::tarjeta($usuario), 'tam' => 'mini'])</a>
        <a href="/app/perfil" class="menu-item" @if (($actual ?? '') === 'perfil') aria-current="page" @endif>
            <svg aria-hidden="true"><use href="#i-persona"/></svg>
            <span>Mi perfil</span>
        </a>
        <button type="button" class="menu-item" data-nox-alternar>
            <svg aria-hidden="true"><use href="#i-rayo"/></svg>
            <span>Esconder a Nox</span>
        </button>
        <form method="POST" action="/app/salir">
            @csrf
            <button type="submit" class="menu-item">
                <svg aria-hidden="true"><use href="#i-salir"/></svg>
                Cerrar sesión
            </button>
        </form>
    </div>

    {{-- Sube al servidor lo que se anotó en el gym sin señal (desde cualquier pantalla) --}}
    <script data-fijo src="@v('/js/gym-sync.js')"></script>
    {{-- Alarma de los recordatorios (suena el tono si la app está abierta cuando llega el aviso) --}}
    <script type="application/json" id="datos-tono">@json($usuario->tonoJson())</script>
    <script data-fijo src="@v('/js/alarma.js')" defer></script>
    {{-- Nox, la mascota: anda por la app --}}
    <template id="nox-plantilla">@include('partials.nox', ['clase' => 'nox-andante'])</template>
    <script data-fijo src="@v('/js/nox-core.js')" defer></script>
    <script data-fijo src="@v('/js/nox-consejos.js')" defer></script>
    <script data-fijo src="@v('/js/nox-vivo.js')" defer></script>
    <script data-fijo src="@v('/js/guia.js')" defer></script>
    {{-- El cursor se desliza al escribir --}}
    <script data-fijo src="@v('/js/escritura.js')" defer></script>
    <script data-fijo src="@v('/js/validacion.js')" defer></script>
    {{-- Todo lo que se abre o se cierra lo hace suave --}}
    <script data-fijo src="@v('/js/despliegue.js')" defer></script>
    {{-- Los campos de hora en a. m. / p. m. --}}
    <script data-fijo src="@v('/js/selectores.js')" defer></script>
    {{-- Música: sigue sonando al cambiar de pantalla (mini reproductor, enfoque y temporizador para dormir) --}}
    <script data-fijo src="@v('/js/musica-player.js')" defer></script>
    {{-- "Hay una versión nueva", si su instalador se quedó atrás --}}
    <script data-fijo src="@v('/js/version.js')" data-versiones='@json(\App\Support\Pwa::VERSIONES)'></script>
    <script>
        // Al cerrar sesión, este dispositivo deja de recibir los avisos de esta cuenta
        document.querySelectorAll('form[action="/app/salir"]').forEach((f) => f.addEventListener('submit', async (e) => {
            if (f.dataset.listo) return;
            e.preventDefault();
            f.dataset.listo = '1';
            // Lo hecho sin internet se sube antes de salir
            if (window.MROff && !(await MROff.salir())) { delete f.dataset.listo; return; }
            f._token.value = document.querySelector('meta[name="csrf-token"]').content;
            if (!navigator.serviceWorker?.controller) return f.submit();
            const quitar = (async () => {
                const sub = await (await navigator.serviceWorker.ready).pushManager?.getSubscription();
                if (!sub) return;
                await fetch('/api/push', { method: 'DELETE', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': f._token.value }, body: JSON.stringify({ endpoint: sub.endpoint }) });
                await sub.unsubscribe();
            })().catch(() => {});
            await Promise.race([quitar, new Promise((ok) => setTimeout(ok, 1500))]);
            f.submit();
        }));
    </script>
    {{-- De aquí para abajo, los scripts de cada pantalla (navegar.js los vuelve a ejecutar al entrar) --}}
    <template id="scripts-pantalla"></template>
    @stack('scripts')
</body>
</html>
