<!DOCTYPE html>
<html lang="es">
<head>
    @include('partials.pwa-head', ['themeColor' => '#000000'])
    <title>{{ config('app.name') }} — Después de la medianoche, viene tu amanecer</title>
    <meta name="description" content="Gym, alimentación, dinero, calendario, recordatorios y tu música en una sola app. Conviértete en tu mejor versión en el tiempo que tú elijas.">
    <script>
        document.documentElement.classList.add('js');
        // Dentro de la app instalada la landing no tiene sentido: ir directo a la app
        var modoApp = matchMedia('(display-mode: standalone), (display-mode: fullscreen), (display-mode: minimal-ui), (display-mode: window-controls-overlay)');
        if (modoApp.matches || navigator.standalone === true || window.MREscritorio) location.replace('/app');
        // Al instalar, Chrome/Edge pasan esta misma pestaña a la ventana de la app sin recargarla:
        // en cuanto se vuelve app, ir a /app.
        modoApp.addEventListener('change', function (e) { if (e.matches) location.replace('/app'); });

        // Animación de entrada: una vez por sesión, se salta con un clic/tecla
        // y no se muestra si la persona pidió menos movimiento o llega a una sección (#...).
        // Al terminar, la luna de la intro VIAJA hasta la luna del hero y se cambia por ella.
        (function () {
            var h = document.documentElement;
            if (matchMedia('(prefers-reduced-motion: reduce)').matches || location.hash) return;
            try { if (sessionStorage.getItem('mr-intro')) return; sessionStorage.setItem('mr-intro', '1'); } catch (e) {}
            // intro: cortina visible · intro-hold: el texto del hero espera · intro-ran: hubo intro en esta carga
            h.classList.add('intro', 'intro-hold', 'intro-ran');

            var terminado = false;
            function salir(rapido) {
                if (terminado) return;
                terminado = true;
                var dur = rapido ? 600 : 1300;
                var luna = document.querySelector('.intro-moon');
                var destino = document.getElementById('moon');
                h.style.setProperty('--intro-dur', dur + 'ms');
                h.classList.add('intro-out');
                h.classList.remove('intro-hold');      // el texto del hero aparece mientras la luna viaja
                if (luna && destino) {
                    var a = luna.getBoundingClientRect(), b = destino.getBoundingClientRect();
                    var dx = (b.left + b.width / 2) - (a.left + a.width / 2);
                    var dy = (b.top + b.height / 2) - (a.top + a.height / 2);
                    var escala = b.width / luna.offsetWidth;
                    luna.style.transform = 'translate(' + dx + 'px,' + dy + 'px) scale(' + escala + ')';
                }
                // Llegó: se oculta la intro y queda la luna real exactamente en el mismo lugar
                setTimeout(function () {
                    h.classList.remove('intro', 'intro-out');
                    h.style.removeProperty('--intro-dur');
                }, dur + 40);
            }
            var reloj = setTimeout(function () { salir(false); }, 2700);
            ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach(function (ev) {
                addEventListener(ev, function () { clearTimeout(reloj); salir(true); }, { once: true, passive: true });
            });
        })();
    </script>
    <link rel="stylesheet" href="@v('/css/landing.css')">
    <link rel="stylesheet" href="@v('/css/scroll.css')">
</head>
<body class="landing">

    {{-- ===== Animación de entrada: la luna se enciende en la oscuridad ===== --}}
    @php
        // Estrellas de la intro: un solo elemento con muchas sombras (muy liviano)
        mt_srand(7);
        $estrellas = fn ($n, $grande) => collect(range(1, $n))->map(fn () =>
            (mt_rand(0, 1000) / 10).'vw '.(mt_rand(0, 1000) / 10).'vh 0 '.(mt_rand(0, 9) < $grande ? '1px' : '0').' rgba(255,255,255,'.(mt_rand(35, 95) / 100).')'
        )->implode(',');
    @endphp
    <div class="intro-screen" aria-hidden="true">
        <div class="intro-backdrop">
            <span class="intro-stars" style="box-shadow: {{ $estrellas(55, 2) }}"></span>
            <span class="intro-stars intro-stars-2" style="box-shadow: {{ $estrellas(30, 4) }}"></span>
        </div>
        <div class="intro-moon">
            <div class="intro-halo-wrap"><div class="intro-halo"></div></div>
            <svg class="intro-crescent" viewBox="0 0 400 400">
                <defs>
                    <radialGradient id="intro-luz" cx="35%" cy="55%" r="70%">
                        <stop offset="0" stop-color="#ffffff"/>
                        <stop offset="1" stop-color="#d9dbe0"/>
                    </radialGradient>
                    <mask id="intro-creciente">
                        <rect width="400" height="400" fill="#000"/>
                        <circle cx="200" cy="200" r="130" fill="#fff"/>
                        <circle cx="254" cy="171" r="114" fill="#000"/>
                    </mask>
                </defs>
                <rect width="400" height="400" fill="url(#intro-luz)" mask="url(#intro-creciente)"/>
            </svg>
            <svg class="intro-spark" viewBox="-1 -1 2 2" style="left:72.5%;top:35.25%;width:10.5%;--d:1.05s"><path d="M0-1Q0 0 1 0Q0 0 0 1Q0 0-1 0Q0 0 0-1Z"/></svg>
            <svg class="intro-spark" viewBox="-1 -1 2 2" style="left:81.25%;top:59.25%;width:6%;--d:1.2s"><path d="M0-1Q0 0 1 0Q0 0 0 1Q0 0-1 0Q0 0 0-1Z"/></svg>
            <svg class="intro-spark" viewBox="-1 -1 2 2" style="left:62.5%;top:68.75%;width:3.5%;--d:1.35s"><path d="M0-1Q0 0 1 0Q0 0 0 1Q0 0-1 0Q0 0 0-1Z"/></svg>
        </div>
        <div class="intro-name-wrap"><p class="intro-name">{{ config('app.name') }}</p></div>
    </div>

    {{-- Cielo de fondo: estrellas que titilan y estrellas fugaces (js/landing.js) --}}
    <canvas id="sky" aria-hidden="true"></canvas>
    <div class="nebula" aria-hidden="true"></div>

    {{-- Íconos de línea (se reutilizan con <use href="#i-...">) --}}
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <defs>
            <symbol id="i-gym" viewBox="0 0 24 24"><path d="M6.5 6.5v11M3.5 9v6M17.5 6.5v11M20.5 9v6M6.5 12h11"/></symbol>
            <symbol id="i-sport" viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M10 2h4M12 2v3"/></symbol>
            <symbol id="i-food" viewBox="0 0 24 24"><path d="M12 7c-2-2-7-1.5-7 4 0 4 3 9 5 9 1 0 1.3-.5 2-.5s1 .5 2 .5c2 0 5-5 5-9 0-5.5-5-6-7-4z"/><path d="M12 7c0-2 1-4 3-4"/></symbol>
            <symbol id="i-money" viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18M16 14.5h2"/></symbol>
            <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></symbol>
            <symbol id="i-bell" viewBox="0 0 24 24"><path d="M6 16v-5a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/></symbol>
            <symbol id="i-music" viewBox="0 0 24 24"><path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/></symbol>
            <symbol id="i-rise" viewBox="0 0 24 24"><path d="M3 18h18M6.5 18a5.5 5.5 0 0 1 11 0M12 6v3M5 10.5l1.8 1.5M19 10.5l-1.8 1.5"/></symbol>
        </defs>
    </svg>

    <header class="nav" id="nav">
        <a href="/" class="brand">
            <span>{{ config('app.name') }}</span>
        </a>
        <nav class="nav-links" aria-label="Secciones">
            <a href="#universo">Módulos</a>
            <a href="#protocolo">Cómo funciona</a>
            <a href="#como-instalar">Instalar</a>
        </nav>
        <button type="button" class="btn btn-ghost" data-install>{{ \App\Support\Pwa::enWindows() ? 'Descargar' : 'Instalar' }}</button>
    </header>

    <main>
        {{-- ===== HERO ===== --}}
        <section class="hero">
            <div class="hero-text">
                <span class="pill rise-in" style="--d:.1s"><span class="dot"></span> Celular · PC · Sin tiendas</span>
                <h1 class="rise-in" style="--d:.25s">
                    Después de la medianoche,
                    <span class="glow-text">viene tu amanecer.</span>
                </h1>
                <p class="lead rise-in" style="--d:.45s">
                    Gym, alimentación, dinero, calendario, recordatorios y tu música en una sola app.
                    Un solo objetivo: convertirte en tu mejor versión en el tiempo que tú elijas.
                </p>

                <div class="cta rise-in" style="--d:.6s">
                    <button type="button" class="btn btn-primary" data-install>
                        <svg class="ic" aria-hidden="true"><use href="#i-rise"/></svg>
                        {{ \App\Support\Pwa::enWindows() ? 'Descargar para Windows' : 'Instalar '.config('app.name') }}
                    </button>
                </div>

                <p class="note" data-installed-msg hidden>✓ App instalada. Ábrela desde tu pantalla de inicio o tu escritorio.</p>
            </div>

            {{-- La luna en el centro y cada área de tu vida orbitando alrededor --}}
            <div class="cosmos rise-in" style="--d:.2s" aria-hidden="true" id="cosmos">
                <div class="orbits">
                <div class="orbit orbit-outer" style="--t:80s">
                    <span class="sat-wrap" style="--a:0deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-sport"/></svg></span></span></span>
                    <span class="sat-wrap" style="--a:72deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-calendar"/></svg></span></span></span>
                    <span class="sat-wrap" style="--a:144deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-bell"/></svg></span></span></span>
                    <span class="sat-wrap" style="--a:216deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-music"/></svg></span></span></span>
                    <span class="sat-wrap" style="--a:288deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-rise"/></svg></span></span></span>
                </div>
                <div class="orbit orbit-inner" style="--t:50s">
                    <span class="sat-wrap" style="--a:30deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-gym"/></svg></span></span></span>
                    <span class="sat-wrap" style="--a:150deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-food"/></svg></span></span></span>
                    <span class="sat-wrap" style="--a:270deg"><span class="sat"><span class="sat-in"><svg class="ic"><use href="#i-money"/></svg></span></span></span>
                </div>
                </div>

                <div class="moon-halo"></div>
                <svg class="moon" viewBox="0 0 400 400" id="moon">
                    <defs>
                        <radialGradient id="moon-luz" cx="35%" cy="55%" r="70%">
                            <stop offset="0" stop-color="#ffffff"/>
                            <stop offset="1" stop-color="#d9dbe0"/>
                        </radialGradient>
                        <mask id="moon-creciente">
                            <rect width="400" height="400" fill="#000"/>
                            <circle cx="200" cy="200" r="130" fill="#fff"/>
                            <circle cx="254" cy="171" r="114" fill="#000"/>
                        </mask>
                    </defs>
                    <rect width="400" height="400" fill="url(#moon-luz)" mask="url(#moon-creciente)"/>
                </svg>
                <div class="moon-stars">
                    <svg class="spark" viewBox="-1 -1 2 2" style="left:72.5%;top:35.25%;width:10.5%;--d:0s"><path d="M0-1Q0 0 1 0Q0 0 0 1Q0 0-1 0Q0 0 0-1Z"/></svg>
                    <svg class="spark" viewBox="-1 -1 2 2" style="left:81.25%;top:59.25%;width:6%;--d:1.2s"><path d="M0-1Q0 0 1 0Q0 0 0 1Q0 0-1 0Q0 0 0-1Z"/></svg>
                    <svg class="spark" viewBox="-1 -1 2 2" style="left:62.5%;top:68.75%;width:3.5%;--d:2.1s"><path d="M0-1Q0 0 1 0Q0 0 0 1Q0 0-1 0Q0 0 0-1Z"/></svg>
                </div>
            </div>

            <a href="#universo" class="scroll-hint" aria-label="Bajar a los módulos">
                <span>Desliza</span><i></i>
            </a>
        </section>
        <script>
            // La luna de la intro mide lo mismo que la del hero (así al llegar coinciden pixel a pixel)
            // y se muestra más pequeña con una escala mientras dura la intro.
            if (document.documentElement.classList.contains('intro')) {
                var mw = document.getElementById('moon').getBoundingClientRect().width;
                var base = Math.min(210, innerWidth * 0.48);
                var pantalla = document.querySelector('.intro-screen');
                pantalla.style.setProperty('--mw', mw + 'px');
                pantalla.style.setProperty('--s0', (base / mw).toFixed(4));
            }
        </script>

        {{-- ===== MÓDULOS ===== --}}
        <section class="section" id="universo">
            <header class="section-head" data-reveal>
                <span class="eyebrow">Tu universo</span>
                <h2>Todo lo que te hace mejor, <span class="glow-text">orbitando en un solo lugar.</span></h2>
                <p>Cada área de tu vida es un planeta. Midnight Rise los pone en la misma órbita para que avances en todos a la vez.</p>
            </header>

            <div class="modules">
                <article class="module" data-reveal style="--d:0s">
                    <svg class="ic"><use href="#i-gym"/></svg>
                    <h3>Gym</h3>
                    <p>Rutinas, series, pesos y récords. Mira cómo sube tu fuerza semana a semana.</p>
                </article>
                <article class="module" data-reveal style="--d:.06s">
                    <svg class="ic"><use href="#i-sport"/></svg>
                    <h3>Planificación deportiva</h3>
                    <p>Arma tu temporada: días de entreno, descanso y objetivos por etapa.</p>
                </article>
                <article class="module" data-reveal style="--d:.12s">
                    <svg class="ic"><use href="#i-food"/></svg>
                    <h3>Alimentación</h3>
                    <p>Comidas, agua y hábitos. Come en función de quien quieres llegar a ser.</p>
                </article>
                <article class="module" data-reveal style="--d:.18s">
                    <svg class="ic"><use href="#i-money"/></svg>
                    <h3>Dinero</h3>
                    <p>Ingresos, gastos y ahorro con metas claras. Sabe a dónde va cada peso.</p>
                </article>
                <article class="module" data-reveal style="--d:.24s">
                    <svg class="ic"><use href="#i-calendar"/></svg>
                    <h3>Calendario</h3>
                    <p>Tu semana completa de un vistazo: entrenos, citas, pagos y pendientes.</p>
                </article>
                <article class="module" data-reveal style="--d:.3s">
                    <svg class="ic"><use href="#i-bell"/></svg>
                    <h3>Recordatorios</h3>
                    <p>Avisos en el momento justo para que la disciplina no dependa de tu memoria.</p>
                </article>
                <article class="module" data-reveal style="--d:.36s">
                    <svg class="ic"><use href="#i-music"/></svg>
                    <h3>Tu música</h3>
                    <p>Tus canciones descargadas, listas para el gym o para concentrarte. Sin internet.</p>
                </article>
                <article class="module module-core" data-reveal style="--d:.42s">
                    <svg class="ic"><use href="#i-rise"/></svg>
                    <h3>Tu progreso</h3>
                    <p>El centro de todo: cuánto has avanzado hacia tu meta, en cada área, cada día.</p>
                </article>
            </div>
        </section>

        {{-- ===== PROTOCOLO ===== --}}
        <section class="section" id="protocolo">
            <header class="section-head" data-reveal>
                <span class="eyebrow">El protocolo</span>
                <h2>De la medianoche <span class="glow-text">al amanecer.</span></h2>
                <p>Eliges una meta y un plazo. La app convierte ese plazo en una noche que termina en tu mejor versión.</p>
            </header>

            <ol class="timeline" id="timeline">
                <li class="phase" data-reveal style="--d:0s">
                    <span class="time">00:00</span>
                    <span class="node"></span>
                    <h3>Medianoche</h3>
                    <p>Define quién quieres ser. Elige tu meta y tu plazo: 30, 60 o 90 días. Midnight Rise arma tu plan.</p>
                </li>
                <li class="phase" data-reveal style="--d:.2s">
                    <span class="time">03:00</span>
                    <span class="node"></span>
                    <h3>Madrugada</h3>
                    <p>Haz el trabajo cuando nadie mira. Entrenos, comidas, gastos y hábitos del día en una sola pantalla.</p>
                </li>
                <li class="phase" data-reveal style="--d:.4s">
                    <span class="time">06:00</span>
                    <span class="node node-sun"></span>
                    <h3>Amanecer</h3>
                    <p>Mira el resultado. Tu progreso en cada área, día a día, hasta que llegue tu amanecer.</p>
                </li>
            </ol>
        </section>

        {{-- ===== INSTALAR ===== --}}
        <section class="section" id="como-instalar">
            <header class="section-head" data-reveal>
                <span class="eyebrow">Instalación</span>
                <h2>Llévala contigo <span class="glow-text">en segundos.</span></h2>
                <p>Sin Play Store ni App Store. Se instala desde aquí y se actualiza sola.</p>
            </header>

            <div class="steps">
                <article class="step" data-platform="android" data-reveal style="--d:0s">
                    <h3>Android</h3>
                    <ol>
                        <li>Abre esta página en <b>Chrome</b>.</li>
                        <li>Toca <b>Instalar</b> arriba, o el menú <b>⋮</b> → <b>Instalar app</b>.</li>
                        <li>Aparece en tu pantalla de inicio.</li>
                    </ol>
                </article>
                <article class="step" data-platform="ios" data-reveal style="--d:.1s">
                    <h3>iPhone</h3>
                    <ol>
                        <li>Abre esta página en <b>Safari</b>.</li>
                        <li>Toca <b>Compartir</b> <span class="kbd">⬆</span>.</li>
                        <li>Elige <b>Agregar a inicio</b>.</li>
                    </ol>
                </article>
                <article class="step" data-platform="desktop" data-reveal style="--d:.2s">
                    <h3>Windows</h3>
                    <ol>
                        <li>Descarga el programa y ábrelo. No hay nada que instalar.</li>
                        <li>Si Windows dice que no lo conoce: <b>Más información</b> → <b>Ejecutar de todas formas</b>.</li>
                        <li>Al cerrar con la <b>✕</b> se queda junto al reloj: la música y las alarmas siguen.</li>
                    </ol>
                    {{-- Los botones "Instalar" también lo descargan si la persona está en Windows: js/install.js --}}
                    <a class="btn btn-primary step-bajar" id="bajar-windows" href="@v('/descargas/MidnightRise.exe')" download="MidnightRise.exe">Descargar para Windows</a>
                    <p class="step-nota">¿Mac o Linux? Abre esta página en <b>Chrome</b> o <b>Edge</b> y haz clic en <b>Instalar</b>.</p>
                </article>
            </div>
        </section>

        {{-- ===== CIERRE: EL AMANECER ===== --}}
        <section class="dawn" id="amanecer">
            <div class="dawn-sky" aria-hidden="true"></div>

            {{-- El sol sale detrás de las montañas, con rayos que giran despacio --}}
            <div class="sun-wrap" aria-hidden="true">
                <div class="sun-rays"></div>
                <div class="sun"></div>
                {{-- Destello de lente: círculos tenues en diagonal desde el sol --}}
                <span class="flare" style="--x:-70%;--y:-95%;--s:34%"></span>
                <span class="flare" style="--x:-140%;--y:-185%;--s:16%"></span>
            </div>

            {{-- Resplandor donde el sol toca el horizonte --}}
            <div class="horizon-glow" aria-hidden="true"></div>

            {{-- Nubes finas iluminadas desde abajo, pasando por delante del sol --}}
            <div class="clouds" aria-hidden="true">
                <span class="cloud c1" style="animation-duration:70s"></span>
                <span class="cloud c2" style="animation-duration:55s"></span>
                <span class="cloud c3" style="animation-duration:90s"></span>
                <span class="cloud c4" style="animation-duration:48s"></span>
            </div>

            {{-- Bandada de pájaros cruzando el cielo --}}
            <div class="birds" aria-hidden="true">
                <svg class="bird" viewBox="0 0 20 8" style="left:0;top:8px;animation-delay:0s"><path d="M1 7Q5.5 1 10 6Q14.5 1 19 7"/></svg>
                <svg class="bird" viewBox="0 0 20 8" style="left:22px;top:0;width:13px;animation-delay:-.2s"><path d="M1 7Q5.5 1 10 6Q14.5 1 19 7"/></svg>
                <svg class="bird" viewBox="0 0 20 8" style="left:40px;top:14px;width:11px;animation-delay:-.35s"><path d="M1 7Q5.5 1 10 6Q14.5 1 19 7"/></svg>
            </div>

            {{-- Colinas lejanas, difuminadas por la bruma dorada --}}
            <svg class="ridge ridge-far" viewBox="0 0 1440 260" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="bruma-lejos" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="rgb(214,128,62)" stop-opacity=".88"/>
                        <stop offset=".35" stop-color="rgb(150,78,38)" stop-opacity=".96"/>
                        <stop offset="1" stop-color="rgb(70,32,14)"/>
                    </linearGradient>
                </defs>
                <path d="M0 150C160 120 300 112 460 124C600 135 690 150 760 152C860 154 980 120 1120 108C1260 96 1360 110 1440 120V260H0Z"/>
            </svg>

            {{-- Partículas de luz flotando en el aire dorado --}}
            @php mt_srand(11); @endphp
            <div class="motes" aria-hidden="true">
                @for ($i = 0; $i < 16; $i++)
                    <span class="mote {{ $i % 2 ? 'mote-b' : '' }}" style="left:{{ mt_rand(8, 92) }}%;bottom:{{ mt_rand(14, 46) }}%;--s:{{ mt_rand(3, 7) }}px;animation-duration:{{ mt_rand(70, 130) / 10 }}s;animation-delay:-{{ mt_rand(0, 120) / 10 }}s"></span>
                @endfor
            </div>

            {{-- Montañas en silueta: la de atrás con el borde iluminado por el sol --}}
            <svg class="ridge ridge-back" viewBox="0 0 1440 220" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="bruma-atras" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#5c3316"/>
                        <stop offset=".4" stop-color="#2a150a"/>
                        <stop offset="1" stop-color="#080503"/>
                    </linearGradient>
                </defs>
                <path class="ridge-fill" d="M0 128C110 96 210 84 330 82C460 80 560 118 680 132C745 139 800 137 860 122C970 94 1070 66 1190 70C1300 74 1380 92 1440 100V220H0Z"/>
                <path class="ridge-rim" d="M0 128C110 96 210 84 330 82C460 80 560 118 680 132C745 139 800 137 860 122C970 94 1070 66 1190 70C1300 74 1380 92 1440 100"/>
            </svg>
            <svg class="ridge ridge-front" viewBox="0 0 1440 140" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="bruma-frente" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="#1c0f06"/>
                        <stop offset=".6" stop-color="#000"/>
                    </linearGradient>
                </defs>
                <path d="M0 84C150 56 290 58 420 74C540 89 640 104 720 106C820 108 930 92 1050 70C1170 48 1320 50 1440 68V140H0Z"/>
            </svg>

            <div class="dawn-text" data-reveal>
                <span class="eyebrow dawn-eyebrow">06:00 · Amanecer</span>
                <h2>Tu amanecer <span class="dawn-glow">empieza esta noche.</span></h2>
                <p>Instálala, define tu meta y da el primer paso hoy.</p>
                <p class="note" data-installed-msg hidden>✓ App instalada. Ábrela desde tu pantalla de inicio o tu escritorio.</p>
                <div class="cta cta-center">
                    <button type="button" class="btn btn-primary btn-dawn" data-install>
                        <svg class="ic" aria-hidden="true"><use href="#i-rise"/></svg>
                        {{ \App\Support\Pwa::enWindows() ? 'Descargar para Windows' : 'Instalar ahora' }}
                    </button>
                </div>
                <ul class="dawn-perks">
                    <li>Gratis</li>
                    <li>Celular y PC</li>
                    <li>Se actualiza sola</li>
                </ul>
            </div>
        </section>
    </main>

    <footer class="footer">
        <a href="/" class="brand">
            <img src="/logo.svg" alt="" width="26" height="26">
            <span>{{ config('app.name') }}</span>
        </a>
        <p>© {{ date('Y') }} {{ config('app.name') }} · Hecho de noche.</p>
        <nav class="footer-legal" aria-label="Legal"><a href="/privacidad">Privacidad</a><a href="/terminos">Términos</a></nav>
    </footer>

    {{-- Ventanita con instrucciones para iPhone (Apple no permite botón de instalar) --}}
    <div id="ios-sheet" class="sheet" hidden>
        <div class="sheet-box">
            <h3>Instalar en iPhone</h3>
            <ol>
                <li>Toca el botón <b>Compartir</b> <span class="kbd">⬆</span> de Safari (abajo).</li>
                <li>Desliza y elige <b>Agregar a inicio</b>.</li>
                <li>Toca <b>Agregar</b>.</li>
            </ol>
            <button class="btn btn-primary" id="ios-sheet-close">Entendido</button>
        </div>
    </div>

    <script src="@v('/js/install.js')"></script>
    <script src="@v('/js/landing.js')"></script>
</body>
</html>
