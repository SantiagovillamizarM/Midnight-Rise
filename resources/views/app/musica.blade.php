@extends('layouts.app')

@section('title', 'Música')

@push('styles')
    <link rel="stylesheet" href="@v('/css/musica.css')">
@endpush

@section('content')
<div class="mu">
    {{-- ================= Portada ================= --}}
    <section class="mu-cab">
        <div>
            <p class="eyebrow"><span class="pulso"></span>Música<button type="button" class="guia-abrir" data-guia-abrir aria-label="Ver el tutorial"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Tutorial</button></p>
            <h1>Música</h1>
            <p class="sub" id="mu-resumen">&nbsp;</p>
        </div>
        <div class="mu-acciones">
            <label class="mu-btn principal">
                <svg aria-hidden="true"><use href="#i-subir"/></svg><span>Subir canciones</span>
                <input type="file" id="mu-archivos" multiple accept="audio/*,.mp3,.m4a,.aac,.ogg,.oga,.opus,.wav,.flac,.webm" hidden>
            </label>
            <button type="button" class="mu-btn" data-enlace-suelto><svg aria-hidden="true"><use href="#i-cadena"/></svg><span>Spotify</span></button>
            <button type="button" class="mu-btn" data-abrir-enfoque><svg aria-hidden="true"><use href="#i-foco"/></svg><span>Enfoque</span></button>
        </div>
    </section>

    {{-- ================= Lo que suena ================= --}}
    <section class="mu-sonando" id="mu-sonando" hidden data-desplegable>
        <div class="mu-son-portada" id="mu-son-portada"></div>
        <div class="mu-son-cuerpo">
            <p class="mu-son-origen" id="mu-son-origen"></p>
            <h2 id="mu-son-titulo"></h2>
            <p class="mu-son-artista" id="mu-son-artista"></p>
            <div class="mu-tiempo">
                <span id="mu-t">0:00</span>
                <input type="range" id="mu-barra" min="0" max="1000" value="0" step="1" aria-label="Posición de la canción">
                <span id="mu-d">0:00</span>
            </div>
            <div class="mu-controles">
                <button type="button" class="mu-c" data-c="aleatorio" aria-label="Aleatorio" aria-pressed="false"><svg aria-hidden="true"><use href="#i-aleatorio"/></svg></button>
                <button type="button" class="mu-c" data-c="anterior" aria-label="Anterior"><svg aria-hidden="true"><use href="#i-anterior"/></svg></button>
                <button type="button" class="mu-c mu-play" data-c="alternar" aria-label="Reproducir"><svg aria-hidden="true"><use href="#i-play"/></svg></button>
                <button type="button" class="mu-c" data-c="siguiente" aria-label="Siguiente"><svg aria-hidden="true"><use href="#i-siguiente"/></svg></button>
                <button type="button" class="mu-c" data-c="repetir" aria-label="Repetir" aria-pressed="false"><svg aria-hidden="true"><use href="#i-repetir"/></svg><i class="mu-una">1</i></button>
            </div>
            <div class="mu-son-pie">
                <label class="mu-vol"><button type="button" data-c="silencio" aria-label="Silenciar"><svg aria-hidden="true"><use href="#i-sonido"/></svg></button><input type="range" id="mu-vol" min="0" max="100" value="90" aria-label="Volumen"></label>
                <button type="button" class="mu-chip" data-abrir-dormir><svg aria-hidden="true"><use href="#i-luna"/></svg><span id="mu-dormir-txt">Dormir</span></button>
            </div>
        </div>
    </section>

    {{-- Sin nada sonando: invitación a subir --}}
    <label class="mu-vacio-grande" id="mu-invita" hidden data-desplegable>
        <span class="mu-invita-icono"><svg aria-hidden="true"><use href="#i-audifonos"/></svg></span>
        <strong>Sube tus canciones</strong>
        <small>Arrastra aquí tus MP3 (o M4A, OGG, WAV, FLAC) o toca para elegirlos. Quedan privados en tu cuenta y suenan aunque cambies de pantalla.</small>
        <input type="file" multiple accept="audio/*,.mp3,.m4a,.aac,.ogg,.oga,.opus,.wav,.flac,.webm" hidden data-archivos>
    </label>

    {{-- Subidas en curso --}}
    <section class="mu-subidas" id="mu-subidas" hidden data-desplegable>
        <header><strong id="mu-subidas-titulo">Subiendo…</strong><button type="button" class="mu-mini" data-cerrar-subidas hidden>Listo</button></header>
        <ul id="mu-subidas-lista"></ul>
    </section>

    {{-- ================= Listas ================= --}}
    <section class="mu-bloque">
        <header class="mu-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-lista"/></svg> Listas</h2>
            <button type="button" class="mu-mini" data-nueva-lista><svg aria-hidden="true"><use href="#i-sumar"/></svg> Lista</button>
        </header>
        <div class="mu-listas" id="mu-listas"></div>
    </section>

    {{-- Una lista abierta --}}
    <section class="mu-bloque mu-detalle" id="mu-detalle" hidden></section>

    {{-- ================= Enlaces sueltos (sin lista) ================= --}}
    <section class="mu-bloque" id="mu-sueltos" hidden data-desplegable>
        <header class="mu-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-cadena"/></svg> Spotify</h2>
            <button type="button" class="mu-mini" data-enlace-suelto><svg aria-hidden="true"><use href="#i-sumar"/></svg> Enlace</button>
        </header>
        <div class="mu-enlaces" id="mu-sueltos-lista"></div>
    </section>

    {{-- ================= Enfoque ================= --}}
    <section class="mu-bloque mu-enfoque" id="mu-enfoque"></section>

    {{-- ================= Biblioteca ================= --}}
    <section class="mu-bloque mu-biblioteca">
        <header class="mu-bloque-cab">
            <h2><svg aria-hidden="true"><use href="#i-nota"/></svg> Tus canciones</h2>
            <div class="mu-filtros">
                <div class="mu-seg" role="group" aria-label="Orden">
                    <button type="button" data-orden="recientes" aria-pressed="true">Recientes</button>
                    <button type="button" data-orden="titulo" aria-pressed="false">A–Z</button>
                    <button type="button" data-orden="escuchas" aria-pressed="false">Más oídas</button>
                </div>
                <button type="button" class="mu-fav-filtro" data-solo-fav aria-pressed="false" aria-label="Solo favoritas" title="Solo favoritas"><svg aria-hidden="true"><use href="#i-corazon"/></svg></button>
                <label class="mu-buscar"><svg aria-hidden="true"><use href="#i-buscar"/></svg><input type="search" id="mu-q" placeholder="Buscar" aria-label="Buscar canciones"></label>
            </div>
        </header>
        <ul class="mu-canciones" id="mu-canciones"></ul>
        <div class="mu-fuera" id="mu-fuera" hidden data-desplegable>
            <div><strong>Oírlas sin internet</strong><small id="mu-fuera-txt"></small><span class="mu-fuera-barra"><i></i></span></div>
            <button type="button" class="mu-mini" data-bajar-todo>Descargar</button>
        </div>
        <p class="mu-uso" id="mu-uso"></p>
    </section>

    {{-- ================= Diálogos ================= --}}
    <dialog class="mu-dlg mu-dlg-chico" id="mu-dlg-lista" aria-labelledby="mu-lista-titulo">
        <form id="mu-form-lista" novalidate>
            <header class="mu-dlg-cab"><h2 id="mu-lista-titulo">Nueva lista</h2><button type="button" class="mu-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></header>
            <label class="mu-campo"><span class="mu-eti">Nombre</span><input type="text" name="nombre" maxlength="40" required data-falta="Ponle un nombre a la lista." placeholder="Ej: Cardio, Estudiar, Domingo"></label>
            <div class="mu-campo"><span class="mu-eti">Para qué momento</span>
                <div class="mu-chips">
                    @foreach (\App\Models\Playlist::MOMENTOS as $k => [$n, $ico])
                        <label><input type="radio" name="momento" value="{{ $k }}" @checked($k === 'otra')><span><svg aria-hidden="true"><use href="#i-{{ $ico }}"/></svg>{{ $k === 'otra' ? 'Otro' : $n }}</span></label>
                    @endforeach
                </div>
            </div>
            <div class="mu-campo"><span class="mu-eti">Color</span><div class="mu-colores" data-colores></div></div>
            <p class="mu-error" data-error hidden></p>
            <footer class="mu-dlg-pie"><button type="button" class="mu-borrar" data-borrar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button><button type="submit" class="mu-guardar">Guardar</button></footer>
        </form>
    </dialog>

    <dialog class="mu-dlg mu-dlg-chico" id="mu-dlg-cancion" aria-labelledby="mu-cancion-titulo">
        <form id="mu-form-cancion" novalidate>
            <header class="mu-dlg-cab"><h2 id="mu-cancion-titulo">Editar canción</h2><button type="button" class="mu-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></header>
            <div class="mu-cancion-cab">
                <label class="mu-portada-editar" title="Cambiar portada"><span data-portada></span><input type="file" accept="image/*" hidden data-nueva-portada><i><svg aria-hidden="true"><use href="#i-imagen"/></svg></i></label>
                <div class="mu-campos">
                    <label class="mu-campo"><span class="mu-eti">Título</span><input type="text" name="titulo" maxlength="150" required data-falta="Ponle un nombre a la canción."></label>
                    <label class="mu-campo"><span class="mu-eti">Artista</span><input type="text" name="artista" maxlength="120"></label>
                </div>
            </div>
            <label class="mu-campo"><span class="mu-eti">Álbum</span><input type="text" name="album" maxlength="120"></label>
            <div class="mu-campo"><span class="mu-eti">En las listas</span><div class="mu-checks" data-en-listas></div></div>
            <p class="mu-error" data-error hidden></p>
            <footer class="mu-dlg-pie"><button type="button" class="mu-borrar" data-borrar><svg aria-hidden="true"><use href="#i-basura"/></svg> Borrar</button><button type="submit" class="mu-guardar">Guardar</button></footer>
        </form>
    </dialog>

    <dialog class="mu-dlg mu-dlg-elegir" id="mu-dlg-elegir" aria-labelledby="mu-elegir-titulo">
        <div class="mu-dlg-cuerpo">
            <header class="mu-dlg-cab"><h2 id="mu-elegir-titulo">Añadir canciones</h2><button type="button" class="mu-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></header>
            <label class="mu-buscar ancho"><svg aria-hidden="true"><use href="#i-buscar"/></svg><input type="search" id="mu-elegir-q" placeholder="Buscar en tus canciones" aria-label="Buscar"></label>
            <ul class="mu-elegir-lista" id="mu-elegir-lista"></ul>
            <footer class="mu-dlg-pie"><span class="mu-elegir-cuenta" id="mu-elegir-cuenta"></span><button type="button" class="mu-guardar" data-guardar-elegidas>Guardar</button></footer>
        </div>
    </dialog>

    <dialog class="mu-dlg mu-dlg-chico" id="mu-dlg-enlace" aria-labelledby="mu-enlace-titulo">
        <form id="mu-form-enlace" novalidate>
            <header class="mu-dlg-cab"><h2 id="mu-enlace-titulo">Añadir de Spotify</h2><button type="button" class="mu-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></header>
            <p class="mu-ayuda">Pega el enlace de una playlist, álbum o canción de Spotify. Suena aquí mismo; para oírla completa, <a href="https://accounts.spotify.com/login?continue=https%3A%2F%2Fopen.spotify.com%2F" target="_blank" rel="noopener">inicia sesión en Spotify</a> y vuelve.</p>
            <label class="mu-campo"><span class="mu-eti">Enlace</span><input type="text" name="url" inputmode="url" autocomplete="off" required data-falta="Pega el enlace." placeholder="https://open.spotify.com/playlist/…"></label>
            <label class="mu-campo"><span class="mu-eti">Nombre (opcional)</span><input type="text" name="titulo" maxlength="150" placeholder="Se toma del enlace"></label>
            <p class="mu-error" data-error hidden></p>
            <footer class="mu-dlg-pie"><button type="submit" class="mu-guardar">Añadir</button></footer>
        </form>
    </dialog>

    <dialog class="mu-dlg mu-dlg-chico" id="mu-dlg-enfoque" aria-labelledby="mu-enfoque-titulo">
        <form id="mu-form-enfoque" novalidate>
            <header class="mu-dlg-cab"><h2 id="mu-enfoque-titulo">Temporizador de enfoque</h2><button type="button" class="mu-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></header>
            <p class="mu-ayuda">Bloques de concentración con descansos. La música suena mientras te enfocas y se pausa en los descansos.</p>
            <div class="mu-pasos">
                @foreach (['trabajo' => ['Enfoque', 'min', 5, 120, 5], 'descanso' => ['Descanso', 'min', 1, 30, 1], 'largo' => ['Descanso largo', 'min', 5, 60, 5], 'cada' => ['Descanso largo cada', 'bloques', 2, 8, 1]] as $k => [$n, $u, $min, $max, $paso])
                    <div class="mu-paso">
                        <span class="mu-eti">{{ $n }}</span>
                        <div class="mu-stepper" data-stepper="{{ $k }}" data-min="{{ $min }}" data-max="{{ $max }}" data-paso="{{ $paso }}">
                            <button type="button" data-menos aria-label="Menos"><svg aria-hidden="true"><use href="#i-menos"/></svg></button>
                            <output><b>0</b> <small>{{ $u }}</small></output>
                            <button type="button" data-mas aria-label="Más"><svg aria-hidden="true"><use href="#i-sumar"/></svg></button>
                        </div>
                    </div>
                @endforeach
            </div>
            <label class="mu-campo"><span class="mu-eti">Música mientras te enfocas</span><select name="lista" data-listas-select></select></label>
            <p class="mu-error" data-error hidden></p>
            <footer class="mu-dlg-pie"><button type="submit" class="mu-guardar"><svg aria-hidden="true"><use href="#i-play"/></svg> Empezar</button></footer>
        </form>
    </dialog>

    <dialog class="mu-dlg mu-dlg-chico" id="mu-dlg-dormir" aria-labelledby="mu-dormir-titulo">
        <div class="mu-dlg-cuerpo">
            <header class="mu-dlg-cab"><h2 id="mu-dormir-titulo">Temporizador para dormir</h2><button type="button" class="mu-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></header>
            <p class="mu-ayuda">La música baja poco a poco en el último minuto y se apaga sola.</p>
            <div class="mu-dormir-opciones">
                @foreach ([15, 30, 45, 60, 90] as $m)<button type="button" data-dormir="{{ $m }}"><b>{{ $m }}</b><small>min</small></button>@endforeach
                <button type="button" data-dormir="fin"><b>Al terminar</b><small>esta canción</small></button>
            </div>
            <button type="button" class="mu-anadir" data-dormir="0" hidden><svg aria-hidden="true"><use href="#i-cerrar"/></svg> Quitar el temporizador</button>
        </div>
    </dialog>

    @php($datosMu = [
        'momentos' => collect(\App\Models\Playlist::MOMENTOS)->map(fn ($m) => ['nombre' => $m[0], 'icono' => $m[1], 'color' => $m[2]]),
        'colores' => \App\Support\Musica::COLORES,
        'formatos' => array_keys(\App\Models\Song::FORMATOS),
        'maxMb' => \App\Models\Song::MAX_MB_ARCHIVO,
    ])
    <script type="application/json" id="datos-mu">@json($datosMu)</script>
</div>
@endsection

@push('scripts')
    <script src="@v('/js/musica.js')" defer></script>
@endpush
