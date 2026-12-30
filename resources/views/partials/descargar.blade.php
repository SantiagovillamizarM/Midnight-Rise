{{-- "Descargar para…": una pestaña por sistema (abre la del dispositivo) con sus pasos y qué hacer si sale una advertencia.
     Las pestañas y los botones los maneja public/js/install.js; sin JavaScript se ven todos los sistemas. --}}
@php
    use App\Support\Pwa;

    $tuyo = Pwa::sistema();
    $sistemas = ['windows' => ['Windows', 'monitor'], 'android' => ['Android', 'celular'], 'linux' => ['Linux', 'terminal'], 'ios' => ['iPhone', 'celular'], 'mac' => ['Mac', 'portatil']];
@endphp
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="i-monitor" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M9 20h6M12 16v4"/></symbol>
    <symbol id="i-celular" viewBox="0 0 24 24"><rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 18h2"/></symbol>
    <symbol id="i-terminal" viewBox="0 0 24 24"><rect x="3" y="4.5" width="18" height="15" rx="2.5"/><path d="m7 9.5 3 2.5-3 2.5M12.5 15H16"/></symbol>
    <symbol id="i-portatil" viewBox="0 0 24 24"><rect x="5" y="5" width="14" height="10" rx="1.8"/><path d="M2.5 19h19"/></symbol>
    <symbol id="i-bajar" viewBox="0 0 24 24"><path d="M12 4v11M7.5 11 12 15.5 16.5 11M5 20h14"/></symbol>
    <symbol id="i-agregar" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="4.5"/><path d="M12 8.5v7M8.5 12h7"/></symbol>
    <symbol id="i-escudo" viewBox="0 0 24 24"><path d="M12 3.5 5 6v5.5c0 4.2 2.8 7.4 7 9 4.2-1.6 7-4.8 7-9V6z"/><path d="M12 9v3.5M12 15.6v.1"/></symbol>
</svg>

<div class="baja" id="descargar" data-sistema="{{ $tuyo }}">
    <div class="baja-tabs" role="tablist" aria-label="Descargar para" data-reveal>
        @foreach ($sistemas as $k => [$nombre, $icono])
            <button type="button" role="tab" id="tab-{{ $k }}" data-para="{{ $k }}" aria-controls="para-{{ $k }}" aria-selected="{{ $k === $tuyo ? 'true' : 'false' }}" @if ($k !== $tuyo) tabindex="-1" @endif>
                <svg class="ic" aria-hidden="true"><use href="#i-{{ $icono }}"/></svg>{{ $nombre }}
            </button>
        @endforeach
    </div>

    <div class="baja-cuerpo" data-reveal>
        {{-- ---------- Windows ---------- --}}
        <article class="baja-panel {{ $tuyo === 'windows' ? 'abierto' : '' }}" id="para-windows" role="tabpanel" aria-labelledby="tab-windows">
            <div class="baja-info">
                <h3>Descargar para Windows</h3>
                <p>Al cerrarla sigue junto al reloj, con tu música y tus alarmas. Trae volumen para Spotify.</p>
                <a class="btn btn-primary" data-archivo href="@v('/descargas/MidnightRise.exe')" download="MidnightRise.exe"><svg class="ic" aria-hidden="true"><use href="#i-bajar"/></svg>Descargar .exe</a>
                <small>{{ Pwa::peso('MidnightRise.exe') }} · Windows 10 y 11</small>
            </div>
            <div class="baja-pasos">
                <h4>Cómo abrirla</h4>
                <ol>
                    <li>Descarga el programa y muévelo a donde lo quieras dejar, como el Escritorio.</li>
                    <li>Ábrelo con doble clic. No hay nada que instalar.</li>
                    <li>Para tenerlo a la mano, clic derecho en su ícono de abajo → <b>Anclar a la barra de tareas</b>.</li>
                </ol>
                <details class="baja-aviso" @if ($tuyo === 'windows') open @endif>
                    <summary><svg class="ic" aria-hidden="true"><use href="#i-escudo"/></svg>¿Windows te muestra una advertencia?</summary>
                    <div>
                        <p>Es normal: avisa de los programas nuevos que casi nadie ha descargado todavía.</p>
                        <ul>
                            <li><b>Edge dice que no se suele descargar:</b> pasa el mouse sobre el archivo, toca <b>⋯</b> → <b>Conservar</b> → <b>Mostrar más</b> → <b>Conservar de todos modos</b>.</li>
                            <li><b>Pantalla azul “Windows protegió su PC”:</b> toca <b>Más información</b> y luego <b>Ejecutar de todas formas</b>.</li>
                            <li><b>El antivirus lo borra:</b> no lo apagues. Descárgalo otra vez desde aquí y, si vuelve a pasar, usa la app en tu celular mientras lo revisamos.</li>
                        </ul>
                        @include('partials.descargar-huella', ['archivo' => 'MidnightRise.exe', 'comando' => 'Get-FileHash "$HOME\Downloads\MidnightRise.exe"', 'donde' => 'PowerShell'])
                    </div>
                </details>
            </div>
        </article>

        {{-- ---------- Android ---------- --}}
        <article class="baja-panel {{ $tuyo === 'android' ? 'abierto' : '' }}" id="para-android" role="tabpanel" aria-labelledby="tab-android">
            <div class="baja-info">
                <h3>Descargar para Android</h3>
                <p>Con su ícono, a pantalla completa y con avisos. Se actualiza sola.</p>
                <a class="btn btn-primary" data-archivo href="@v('/descargas/MidnightRise.apk')" download="MidnightRise.apk"><svg class="ic" aria-hidden="true"><use href="#i-bajar"/></svg>Descargar .apk</a>
                <small>{{ Pwa::peso('MidnightRise.apk') }} · Android 7 o más nuevo, con Chrome</small>
                <button type="button" class="baja-otra" data-navegador="android">Prefiero instalarla desde Chrome, sin el archivo</button>
            </div>
            <div class="baja-pasos">
                <h4>Cómo instalarla</h4>
                <ol>
                    <li>Descarga el archivo desde tu celular y ábrelo desde el aviso de descarga.</li>
                    <li>Si dice que no puede instalar apps desconocidas: <b>Configuración</b> → activa <b>Permitir de esta fuente</b> → vuelve atrás.</li>
                    <li>Toca <b>Instalar</b> y ábrela.</li>
                    <li>Al terminar, puedes volver a apagar ese permiso. La app sigue funcionando.</li>
                </ol>
                <details class="baja-aviso" @if ($tuyo === 'android') open @endif>
                    <summary><svg class="ic" aria-hidden="true"><use href="#i-escudo"/></svg>¿Android te muestra una advertencia?</summary>
                    <div>
                        <p>Es normal: avisa de toda app que no viene de Play Store.</p>
                        <ul>
                            <li><b>“El archivo podría ser dañino”:</b> toca <b>Descargar de todos modos</b>.</li>
                            <li><b>Play Protect no la conoce:</b> si te ofrece analizarla, acepta. Si no, <b>Más detalles</b> → <b>Instalar de todas formas</b>.</li>
                            <li><b>No te deja continuar</b> (pasa en algunos Samsung con el bloqueador automático): no apagues la protección. Instálala desde Chrome: menú <b>⋮</b> → <b>Instalar app</b>. Es la misma.</li>
                        </ul>
                        @include('partials.descargar-huella', ['archivo' => 'MidnightRise.apk'])
                    </div>
                </details>
            </div>
        </article>

        {{-- ---------- Linux ---------- --}}
        <article class="baja-panel {{ $tuyo === 'linux' ? 'abierto' : '' }}" id="para-linux" role="tabpanel" aria-labelledby="tab-linux">
            <div class="baja-info">
                <h3>Descargar para Linux</h3>
                <p>Al cerrarla sigue sonando. Vuelve a abrirla o toca la luna de la barra. Trae volumen para Spotify.</p>
                <a class="btn btn-primary" data-archivo href="@v('/descargas/MidnightRise.deb')" download="MidnightRise.deb"><svg class="ic" aria-hidden="true"><use href="#i-bajar"/></svg>Descargar .deb</a>
                <small>Ubuntu, Linux Mint y Debian de 64 bits (Intel o AMD)</small>
                <button type="button" class="baja-otra" data-navegador="linux">¿Fedora, Arch u otro? Instálala desde Chrome</button>
            </div>
            <div class="baja-pasos">
                <h4>Cómo instalarla</h4>
                <ol>
                    <li>Abre el archivo con doble clic, toca <b>Instalar</b> y escribe tu contraseña.</li>
                    <li>Espera unos minutos: mientras instala, descarga 124 MB más.</li>
                    <li>Búscala en tus aplicaciones como <b>Midnight Rise</b>.</li>
                </ol>
                <p class="baja-comando-eti">Si el doble clic no la instala, abre una terminal en la carpeta donde quedó y pega esto:</p>
                @include('partials.descargar-comando', ['comando' => 'sudo apt install ./MidnightRise.deb'])
                <details class="baja-aviso" @if ($tuyo === 'linux') open @endif>
                    <summary><svg class="ic" aria-hidden="true"><use href="#i-escudo"/></svg>¿Te dice que no es seguro?</summary>
                    <div>
                        <p>Es normal: avisa de todo paquete que no viene de la tienda de tu sistema.</p>
                        <ul>
                            <li><b>“Potencialmente inseguro” o “de terceros”:</b> toca <b>Instalar</b> de todas formas.</li>
                            <li><b>Se instaló sin internet:</b> al abrirla te pide la contraseña y termina la descarga.</li>
                            <li><b>Para quitarla:</b> <code>sudo apt remove midnight-rise</code></li>
                        </ul>
                        @include('partials.descargar-huella', ['archivo' => 'MidnightRise.deb', 'comando' => 'sha256sum MidnightRise.deb', 'donde' => 'la terminal'])
                    </div>
                </details>
            </div>
        </article>

        {{-- ---------- iPhone ---------- --}}
        <article class="baja-panel {{ $tuyo === 'ios' ? 'abierto' : '' }}" id="para-ios" role="tabpanel" aria-labelledby="tab-ios">
            <div class="baja-info">
                <h3>Instalar en iPhone</h3>
                <p>Aquí no hay archivo: Apple solo deja agregarla desde Safari. Queda con su ícono, como cualquier app.</p>
                <button type="button" class="btn btn-primary" data-navegador="ios"><svg class="ic" aria-hidden="true"><use href="#i-agregar"/></svg>Agregar desde el navegador</button>
                <small>iOS 16.4 o más nuevo para recibir avisos</small>
            </div>
            <div class="baja-pasos">
                <h4>Cómo instalarla</h4>
                <ol>
                    <li>Abre esta página en <b>Safari</b>.</li>
                    <li>Toca <b>Compartir</b> <span class="kbd">⬆</span>.</li>
                    <li>Elige <b>Agregar a inicio</b> y toca <b>Agregar</b>.</li>
                </ol>
            </div>
        </article>

        {{-- ---------- Mac ---------- --}}
        <article class="baja-panel {{ $tuyo === 'mac' ? 'abierto' : '' }}" id="para-mac" role="tabpanel" aria-labelledby="tab-mac">
            <div class="baja-info">
                <h3>Instalar en Mac</h3>
                <p>Se instala desde el navegador, sin descargar archivos. Para que la música siga, minimízala en vez de cerrarla.</p>
                <button type="button" class="btn btn-primary" data-navegador="mac"><svg class="ic" aria-hidden="true"><use href="#i-agregar"/></svg>Agregar desde el navegador</button>
                <small>Con Chrome, Edge o Safari (macOS 14 o más nuevo)</small>
            </div>
            <div class="baja-pasos">
                <h4>Cómo instalarla</h4>
                <ol>
                    <li>Abre esta página en tu Mac.</li>
                    <li><b>Chrome o Edge:</b> toca <b>Agregar desde el navegador</b> y confirma.</li>
                    <li><b>Safari:</b> en el menú de arriba, <b>Archivo</b> → <b>Agregar al Dock</b>.</li>
                    <li>Queda con tus demás aplicaciones.</li>
                </ol>
            </div>
        </article>
    </div>
    <p class="baja-pie" data-reveal>Descárgala solo desde esta página. Si te la pasan por otro lado, no podemos saber qué trae.</p>
</div>
