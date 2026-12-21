<!DOCTYPE html>
<html lang="es">
<head>
    @include('partials.solo-instalada')
    @include('partials.pwa-head', ['themeColor' => '#000000'])
    <title>@yield('title') — {{ \App\Support\Pwa::nombre() }}</title>
    <link rel="stylesheet" href="@v('/css/auth.css')">
</head>
{{-- "entrada": animación al abrir. Si volvió con errores del formulario, no se repite. --}}
<body class="auth {{ $errors->any() ? '' : 'entrada' }}">
    {{-- Íconos (se usan con <use href="#i-...">) --}}
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <symbol id="i-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/></symbol>
        <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/></symbol>
        <symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20c1.3-3.6 4.1-5.4 7.5-5.4s6.2 1.8 7.5 5.4"/></symbol>
        <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/></symbol>
        <symbol id="i-eye-off" viewBox="0 0 24 24"><path d="M10.6 5.6A9.8 9.8 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-2.6 3.4M6.4 6.9C3.9 8.6 2.5 12 2.5 12S6 18.5 12 18.5c1.7 0 3.2-.5 4.5-1.2"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2M3.5 3.5l17 17"/></symbol>
        <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
        <symbol id="i-flame" viewBox="0 0 24 24"><path d="M12 21c3.9 0 6.5-2.6 6.5-6.2 0-4.3-3.6-6.3-4.4-10.3-2.3 1.4-3.6 3.7-3.6 6-1-.6-1.7-1.8-1.8-3.1C6.8 9.1 5.5 11.4 5.5 14.8 5.5 18.4 8.1 21 12 21Z"/></symbol>
        <symbol id="i-gym" viewBox="0 0 24 24"><path d="M6.5 7v10M17.5 7v10M3.5 9.5v5M20.5 9.5v5M6.5 12h11"/></symbol>
        <symbol id="i-target" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r=".8"/></symbol>
    </svg>

    <div class="auth-shell">
        {{-- Panel del formulario --}}
        <section class="auth-panel">
            <header class="auth-brand">
                <svg class="brand-moon" viewBox="0 0 400 400" aria-hidden="true">
                    <defs>
                        <mask id="brand-creciente">
                            <rect width="400" height="400" fill="#000"/>
                            <circle cx="200" cy="200" r="130" fill="#fff"/>
                            <circle cx="254" cy="171" r="114" fill="#000"/>
                        </mask>
                    </defs>
                    <rect width="400" height="400" fill="#fff" mask="url(#brand-creciente)"/>
                    <path fill="#fff" d="M290 120Q290 141 311 141Q290 141 290 162Q290 141 269 141Q290 141 290 120Z"/>
                </svg>
                <span>{{ config('app.name') }}</span>
            </header>

            <main class="auth-main">
                <p class="auth-eyebrow"><span class="pulso"></span>@yield('eyebrow')</p>
                <h1>@yield('heading')</h1>
                <p class="auth-sub">@yield('sub')</p>

                @yield('content')
            </main>

            <footer class="auth-foot">© {{ date('Y') }} {{ config('app.name') }} · Hecho de noche</footer>
        </section>

        {{-- Escena: planeta con anillo, guías tipo HUD, niebla y tarjetas flotantes --}}
        <aside class="auth-scene" aria-hidden="true">
            <div class="fog fog-a"></div>
            <div class="fog fog-b"></div>
            <div class="stars"></div>

            <div class="hud">
                <span class="hud-v"></span>
                <span class="hud-h"></span>
                <span class="hud-end t"></span><span class="hud-end b"></span>
                <span class="hud-end l"></span><span class="hud-end r"></span>
                <span class="hud-label t">N · 00:00 — Medianoche</span>
                <span class="hud-label b">S · 06:00 — Amanecer</span>
                <span class="hud-label l">Protocolo</span>
                <span class="hud-label r">090 días</span>
                <span class="ticks tl"><i></i><i></i><i></i><i></i><i></i></span>
                <span class="ticks br"><i></i><i></i><i></i><i></i><i></i></span>
            </div>

            <div class="orbit">
                <svg class="orbit-guide" viewBox="0 0 100 100">
                    <circle cx="50" cy="50" r="48" />
                </svg>
                {{-- Polvo exterior (otra inclinación, gira más lento: da profundidad) --}}
                <div class="dust"><div class="dust-tilt"><canvas class="dust-spin"></canvas></div></div>
                {{-- Disco: mitad de atrás, luz curvada por el agujero, agujero, mitad de adelante --}}
                <span class="halo"></span>
                <div class="ring ring-back"><div class="ring-tilt"><canvas class="ring-spin"></canvas></div></div>
                <canvas class="vol vol-back"></canvas>
                <canvas class="lens"></canvas>
                <div class="planet"></div>
                <div class="ring ring-front"><div class="ring-tilt"><canvas class="ring-spin"></canvas></div></div>
                <canvas class="vol vol-front"></canvas>
                <span class="spark s1"></span>
                <span class="spark s2"></span>
            </div>

            <div class="chip chip-1">
                <span class="chip-icon"><svg><use href="#i-flame"/></svg></span>
                <span class="chip-text"><small>Racha</small><b>12 noches</b></span>
                <span class="chip-week"><i class="on"></i><i class="on"></i><i class="on"></i><i class="on"></i><i class="on"></i><i></i><i></i></span>
            </div>
            <div class="chip chip-2">
                <span class="chip-icon"><svg><use href="#i-gym"/></svg></span>
                <span class="chip-text"><small>Gym · Hoy</small><b>Pierna — 18:00</b></span>
            </div>
            <div class="chip chip-3">
                <span class="chip-icon"><svg><use href="#i-target"/></svg></span>
                <span class="chip-text"><small>Protocolo</small><b>Día 34 de 90</b></span>
                <span class="chip-bar"><i></i></span>
            </div>

        </aside>
    </div>

    <script src="@v('/js/auth.js')"></script>
</body>
</html>
