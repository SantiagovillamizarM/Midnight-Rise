@extends('layouts.app')

@section('title', 'Mi perfil')

@push('styles')
    <link rel="stylesheet" href="@v('/css/recordatorios.css')">
    <link rel="stylesheet" href="@v('/css/perfil.css')">
@endpush

@section('content')
@php
    $p = $datosPerfil;
    $est = $p['estilo'];
    $tema = $est['tema'] ?? [232, 240, 70];
    $temaClave = $est['tema'] ? (collect(\App\Support\Perfil::TEMAS)->search(fn ($x) => [$x[1], $x[2], $x[3]] === $est['tema']) ?: 'propio') : 'ninguno';
    $miColor = str_starts_with($p['portada'], '#');
    $coloresMio = \App\Support\Perfil::colores($miColor ? $p['portada'] : '#7b6cf6');
    $emojis = ['😀', '😎', '🥳', '😌', '😴', '🤒', '🤓', '🧠', '🔥', '💪', '🏋️', '🏃', '⚽', '🚴', '🧘', '🎮', '🎧', '🎵', '📚', '💻', '☕', '🍕', '🥗', '💧', '🌙', '⭐', '✨', '🌈', '❤️', '💜', '💙', '💚', '🎯', '✅', '⏳', '🚀', '🌊', '🌲', '🐱', '🐶', '🦊', '🎉', '🙏', '📈', '💸', '✈️', '🏖️', '🎬'];
@endphp
<div class="pf rc" style="--h1:{{ $tema[0] }};--h2:{{ $tema[1] }};--s:{{ $tema[2] }}">
    {{-- ================= Tu tarjeta de perfil ================= --}}
    <section class="pf-cabeza">
        @include('partials.perfil.tarjeta', ['t' => $p, 'tam' => 'grande', 'editable' => true])
    </section>

    {{-- ================= Pestañas ================= --}}
    <nav class="pf-tabs" role="tablist" aria-label="Secciones del perfil">
        <button type="button" role="tab" data-tab="perfil" aria-selected="true"><svg aria-hidden="true"><use href="#i-persona"/></svg><span>Perfil</span></button>
        <button type="button" role="tab" data-tab="seguridad" aria-selected="false"><svg aria-hidden="true"><use href="#i-escudo"/></svg><span>Seguridad</span></button>
        <button type="button" role="tab" data-tab="preferencias" aria-selected="false"><svg aria-hidden="true"><use href="#i-ajustes"/></svg><span>Ajustes</span></button>
        <button type="button" role="tab" data-tab="cuenta" aria-selected="false"><svg aria-hidden="true"><use href="#i-disco"/></svg><span>Cuenta</span></button>
        <i class="pf-tabs-marca" aria-hidden="true"></i>
    </nav>

    <div class="pf-paneles" id="pf-paneles">
        {{-- ---------- Perfil (estilo Discord, gratis) ---------- --}}
        <section class="pf-panel" data-panel="perfil" role="tabpanel">
            <form class="pf-editor" id="pf-form" autocomplete="off" novalidate>
                <div class="pf-editor-col">
                    <div class="pf-bloque">
                        <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-persona"/></svg>Cómo te ven</h2>
                        <div class="pf-dos">
                            <label class="pf-campo">
                                <span class="pf-eti">Nombre</span>
                                <input type="text" name="nombre" maxlength="60" required value="{{ $p['nombre'] }}" autocomplete="name">
                            </label>
                            <label class="pf-campo">
                                <span class="pf-eti">Pronombres</span>
                                <input type="text" name="pronombres" maxlength="30" value="{{ $p['pronombres'] }}" placeholder="él/ella…" list="pf-pron-ideas">
                                <datalist id="pf-pron-ideas"><option value="él"><option value="ella"><option value="él/ella"><option value="cualquiera"></datalist>
                            </label>
                        </div>
                        <label class="pf-campo">
                            <span class="pf-eti">Nombre de usuario</span>
                            <span class="pf-usuario">
                                <i aria-hidden="true">@</i>
                                <input type="text" name="usuario" maxlength="21" value="{{ $p['usuario'] }}" placeholder="tu.usuario" autocapitalize="none" spellcheck="false" inputmode="text">
                                <em class="pf-estado" id="pf-u-estado" aria-hidden="true"></em>
                            </span>
                            <small class="pf-ayuda" id="pf-u-ayuda" aria-live="polite">Con él también puedes entrar a la app. Letras, números, punto y guion bajo.</small>
                        </label>
                        <div class="pf-sugerencias" id="pf-sugerencias" data-desplegable hidden></div>
                        <div class="pf-campo">
                            <span class="pf-eti">Estado</span>
                            <div class="pf-estado-caja">
                                <button type="button" class="pf-emoji-btn" id="pf-emoji-btn" aria-haspopup="true" aria-expanded="false" aria-label="Elegir emoji"></button>
                                <input type="hidden" name="estado_emoji" value="{{ $p['estado']['emoji'] }}">
                                <input type="text" name="estado_texto" maxlength="80" value="{{ $p['estado']['texto'] }}" placeholder="¿En qué andas? Ej: Entrenando para mi primera carrera">
                                <button type="button" class="pf-limpiar" data-limpiar-estado aria-label="Quitar estado"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
                                <div class="pf-emojis" id="pf-emojis" hidden>
                                    @foreach ($emojis as $em)<button type="button" data-emoji="{{ $em }}">{{ $em }}</button>@endforeach
                                </div>
                            </div>
                        </div>
                        <label class="pf-campo">
                            <span class="pf-eti">Sobre mí <small class="pf-contador" id="pf-bio-n">0/190</small></span>
                            <textarea name="bio" maxlength="190" rows="3" placeholder="Cuenta algo de ti, lo que estás logrando o lo que te motiva">{{ $p['bio'] }}</textarea>
                        </label>
                    </div>

                    <div class="pf-bloque" id="pf-portadas">
                        <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-imagen"/></svg>Portada</h2>
                        <div class="pf-ops pf-ops-escenas">
                            @foreach (\App\Support\Perfil::PORTADAS as $clave => [$nombre, $ca, $cb])
                                <label class="pf-op" title="{{ $nombre }}">
                                    <input type="radio" name="portada" value="{{ $clave }}" @checked($p['portada'] === $clave)>
                                    <span class="pf-op-escena pf-op-color" data-clave="{{ $clave }}" data-pa="{{ $ca }}" data-pb="{{ $cb }}" style="--pa:{{ $ca }};--pb:{{ $cb }}"></span>
                                    <small>{{ $nombre }}</small>
                                </label>
                            @endforeach
                            <label class="pf-op pf-op-mio" title="Un color a tu gusto">
                                <input type="radio" name="portada" value="color" @checked($miColor) aria-haspopup="dialog" aria-controls="pf-paleta">
                                <span class="pf-op-escena pf-op-color" id="pf-color-vista" style="--pa:{{ $coloresMio[0] }};--pb:{{ $coloresMio[1] }}"><svg aria-hidden="true"><use href="#i-pincel"/></svg></span>
                                <small>A tu gusto</small>
                            </label>
                            <label class="pf-op pf-op-propia" id="pf-op-propia" title="Tu imagen" @unless ($p['banner']) hidden @endunless>
                                <input type="radio" name="portada" value="propia" @checked($p['portada'] === 'propia')>
                                <span class="pf-op-escena"><img src="{{ $p['banner'] }}" alt=""></span>
                                <small>Tu imagen</small>
                                <button type="button" class="pf-op-x" data-quitar-portada aria-label="Quitar tu imagen"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
                            </label>
                            <label class="pf-op pf-op-subir" title="Subir una imagen o GIF">
                                <span class="pf-op-escena"><svg aria-hidden="true"><use href="#i-subir"/></svg><b>Subir</b></span>
                                <small>Imagen o GIF</small>
                                <input type="file" id="pf-portada-archivo" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                            </label>
                        </div>
                        <input type="hidden" id="pf-color" value="{{ $miColor ? $p['portada'] : '#7b6cf6' }}">
                        {{-- Selector de color propio (el del sistema no va con la app) --}}
                        <div class="pf-paleta" id="pf-paleta" role="dialog" aria-label="Color de tu portada" hidden>
                            <div class="pf-paleta-cab">
                                <span class="pf-paleta-muestra" data-p-muestra></span>
                                <b>Color de tu portada</b>
                                <button type="button" class="pf-paleta-x" data-p-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
                            </div>
                            <div class="pf-paleta-sv" data-p-sv role="slider" tabindex="0" aria-label="Saturación y brillo" aria-valuetext=""><i data-p-sv-punto></i></div>
                            <div class="pf-paleta-tono" data-p-tono role="slider" tabindex="0" aria-label="Tono" aria-valuemin="0" aria-valuemax="360" aria-valuenow="0"><i data-p-tono-punto></i></div>
                            <div class="pf-paleta-fila">
                                <label class="pf-paleta-hex"><span>#</span><input type="text" data-p-hex maxlength="7" spellcheck="false" autocomplete="off" aria-label="Código del color"></label>
                                <button type="button" class="pf-paleta-gotero" data-p-gotero aria-label="Tomar un color de la pantalla" title="Tomar un color de la pantalla" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 5.5 4 4M4 20l1-4 9.2-9.2a2 2 0 0 1 2.8 0l1.2 1.2a2 2 0 0 1 0 2.8L9 20Z"/></svg></button>
                            </div>
                            <div class="pf-paleta-sug">
                                @foreach (['#9aa6ff', '#7b6cf6', '#c084fc', '#f472b6', '#fb7185', '#fb923c', '#facc15', '#4ade80', '#2dd4bf', '#38bdf8', '#64748b', '#1e1b4b'] as $c)
                                    <button type="button" data-p-sug="{{ $c }}" style="--c:{{ $c }}" aria-label="Color {{ $c }}"></button>
                                @endforeach
                            </div>
                            <button type="button" class="pf-btn chico principal" data-p-listo>Listo</button>
                        </div>
                    </div>

                    <div class="pf-bloque">
                        <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-pincel"/></svg>Tema del perfil</h2>
                        <div class="pf-temas">
                            <label class="pf-tema" title="Sin tema"><input type="radio" name="tema_clave" value="ninguno" @checked($temaClave === 'ninguno')><span class="nada"></span><small>Ninguno</small></label>
                            @foreach (\App\Support\Perfil::TEMAS as $clave => [$nombre, $h1, $h2, $sat])
                                <label class="pf-tema" title="{{ $nombre }}" style="--h1:{{ $h1 }};--h2:{{ $h2 }};--s:{{ $sat }}"><input type="radio" name="tema_clave" value="{{ $clave }}" data-tema="{{ $h1 }},{{ $h2 }},{{ $sat }}" @checked($temaClave === $clave)><span></span><small>{{ $nombre }}</small></label>
                            @endforeach
                            <label class="pf-tema" title="A tu gusto"><input type="radio" name="tema_clave" value="propio" @checked($temaClave === 'propio')><span class="propio"><svg aria-hidden="true"><use href="#i-ajustes"/></svg></span><small>A tu gusto</small></label>
                        </div>
                        <div class="pf-tonos" id="pf-tonos" data-desplegable @if ($temaClave === 'ninguno') hidden @endif>
                            <label class="pf-tono"><span>Color principal</span><input type="range" name="h1" min="0" max="359" value="{{ $tema[0] }}" class="hue"></label>
                            <label class="pf-tono"><span>Color de fondo</span><input type="range" name="h2" min="0" max="359" value="{{ $tema[1] }}" class="hue"></label>
                            <label class="pf-tono"><span>Intensidad</span><input type="range" name="s" min="0" max="100" value="{{ $tema[2] }}" class="sat"></label>
                        </div>
                    </div>

                    <div class="pf-bloque">
                        <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-rayo"/></svg>Efecto del perfil</h2>
                        <div class="pf-ops pf-ops-efectos">
                            @foreach (\App\Support\Perfil::EFECTOS as $clave => $nombre)
                                <label class="pf-op" title="{{ $nombre }}">
                                    <input type="radio" name="efecto" value="{{ $clave }}" @checked($est['efecto'] === $clave)>
                                    <span class="pf-op-efecto"><span class="tj-efecto" data-efecto="{{ $clave }}">@include('partials.perfil.efecto', ['clave' => $clave])</span>@if ($clave === 'ninguno')<svg aria-hidden="true"><use href="#i-cerrar"/></svg>@endif</span>
                                    <small>{{ $nombre }}</small>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="pf-bloque">
                        <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-lapiz"/></svg>Estilo del nombre</h2>
                        <span class="pf-eti">Letra</span>
                        <div class="pf-chips">
                            @foreach (\App\Support\Perfil::FUENTES as $clave => $nombre)
                                <label class="pf-chip"><input type="radio" name="fuente" value="{{ $clave }}" @checked($est['fuente'] === $clave)><span class="nf-{{ $clave }}">{{ $nombre }}</span></label>
                            @endforeach
                        </div>
                        <span class="pf-eti">Efecto</span>
                        <div class="pf-chips">
                            @foreach (\App\Support\Perfil::NOMBRES as $clave => $nombre)
                                <label class="pf-chip"><input type="radio" name="estilo_nombre" value="{{ $clave }}" @checked($est['nombre'] === $clave)><span><b class="ne-{{ $clave }}">{{ $nombre }}</b></span></label>
                            @endforeach
                        </div>
                    </div>
                    <p class="pf-error" data-error hidden></p>
                </div>

                <aside class="pf-vista" aria-label="Vista previa">
                    <span class="pf-eti">Vista previa</span>
                    @include('partials.perfil.tarjeta', ['t' => $p, 'tam' => 'mini'])
                </aside>
            </form>
        </section>

        {{-- ---------- Seguridad ---------- --}}
        <section class="pf-panel" data-panel="seguridad" role="tabpanel" hidden>
            <div class="pf-bloque">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-candado"/></svg>Entrar a tu cuenta</h2>
                <div class="pf-fila">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-correo"/></svg></span>
                    <span class="pf-fila-txt"><strong>Correo</strong><small id="pf-correo">{{ $p['correo'] }}</small></span>
                    <a href="/app/confirmar" class="pf-btn chico" id="pf-confirmar" @if (! $p['confirmarCorreo']) hidden @endif>Confirmar</a>
                    <button type="button" class="pf-btn chico" data-abrir="dlg-correo">Cambiar</button>
                </div>
                <div class="pf-fila">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-candado"/></svg></span>
                    <span class="pf-fila-txt"><strong>Contraseña</strong><small id="pf-clave-txt"></small></span>
                    <button type="button" class="pf-btn chico" data-abrir="dlg-clave" id="pf-clave-btn">Cambiar</button>
                </div>
                <div class="pf-fila" id="pf-google" @unless ($p['google']) hidden @endunless>
                    <span class="pf-fila-ic google"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#fff" stroke="none" d="M21.6 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.7 3-4.3 3-7.3Z"/><path fill="#fff" stroke="none" opacity=".75" d="M12 22c2.7 0 5-.9 6.6-2.4l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3.1v2.6A10 10 0 0 0 12 22Z"/><path fill="#fff" stroke="none" opacity=".55" d="M6.4 14c-.2-.6-.3-1.3-.3-2s.1-1.4.3-2V7.4H3.1a10 10 0 0 0 0 9.2Z"/><path fill="#fff" stroke="none" opacity=".9" d="M12 5.9c1.5 0 2.8.5 3.8 1.5l2.9-2.9A10 10 0 0 0 3.1 7.4L6.4 10C7.2 7.7 9.4 5.9 12 5.9Z"/></svg></span>
                    <span class="pf-fila-txt"><strong>Google</strong><small>Conectada: puedes entrar con tu cuenta de Google.</small></span>
                </div>
            </div>
            <div class="pf-bloque">
                <div class="pf-bloque-cab">
                    <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-pc"/></svg>Dónde tienes la sesión abierta</h2>
                    <button type="button" class="pf-btn chico peligro-suave" data-cerrar-otras hidden>Cerrar las demás</button>
                </div>
                <ul class="pf-sesiones" id="pf-sesiones" data-desplegable></ul>
            </div>
        </section>

        {{-- ---------- Ajustes (todo en un lugar) ---------- --}}
        <section class="pf-panel" data-panel="preferencias" role="tabpanel" hidden>
            <div class="pf-bloque">
                <div class="pf-bloque-cab">
                    <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-pesa"/></svg>Tu cuerpo</h2>
                    <a class="pf-btn chico" href="/app/gym/perfil">{{ $p['cuerpo'] ? 'Editar' : 'Completar' }}</a>
                </div>
                @if ($c = $p['cuerpo'])
                    <dl class="pf-datos">
                        @if ($c['edad']) <div><dt>Edad</dt><dd>{{ $c['edad'] }} años</dd></div> @endif
                        @if ($c['altura']) <div><dt>Altura</dt><dd>{{ rtrim(rtrim(number_format($c['altura'], 1, ',', ''), '0'), ',') }} cm</dd></div> @endif
                        @if ($c['peso']) <div><dt>Peso</dt><dd>{{ rtrim(rtrim(number_format($c['peso'], 1, ',', ''), '0'), ',') }} kg</dd></div> @endif
                        @if ($c['sexo']) <div><dt>Sexo</dt><dd>{{ $c['sexo'] }}</dd></div> @endif
                        @if ($c['objetivo']) <div><dt>Objetivo</dt><dd>{{ $c['objetivo'] }}</dd></div> @endif
                        @if ($c['nivel']) <div><dt>Experiencia</dt><dd>{{ $c['nivel'] }}</dd></div> @endif
                    </dl>
                    <p class="pf-ayuda">Con estos datos se calculan tus calorías, tu meta de agua y las rutinas del gym.</p>
                @else
                    <p class="pf-ayuda">Aún no los has llenado. Con tu edad, altura y objetivo la app calcula tus calorías, tu meta de agua y arma tus rutinas.</p>
                @endif
            </div>

            <div class="pf-bloque pf-avisos">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-campana"/></svg>Avisos y tono</h2>
                @include('partials.avisos-panel')
            </div>

            <div class="pf-bloque">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-ajustes"/></svg>La app</h2>
                <label class="pf-fila pf-interruptor">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-gota"/></svg></span>
                    <span class="pf-fila-txt"><strong>Recordarme tomar agua</strong><small>Un aviso cada cierto tiempo durante el día.</small></span>
                    <input type="checkbox" id="pf-agua" @checked($p['agua'])><i aria-hidden="true"></i>
                </label>
                <label class="pf-fila pf-interruptor">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-patita"/></svg></span>
                    <span class="pf-fila-txt"><strong>Nox en la pantalla</strong><small>Tu compañero que anda por la app (en este dispositivo).</small></span>
                    <input type="checkbox" id="pf-nox" checked><i aria-hidden="true"></i>
                </label>
                <label class="pf-fila">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-moneda"/></svg></span>
                    <span class="pf-fila-txt"><strong>Moneda</strong><small>La que usas en Dinero. No convierte lo que ya anotaste.</small></span>
                    <select id="pf-moneda" class="pf-select" data-buscar="Moneda" data-pista="Busca por país, nombre o código">
@foreach (\App\Support\Dinero::MONEDAS as $region => $lista)
<optgroup label="{{ $region }}">@foreach ($lista as $cod => $m)<option value="{{ $cod }}" data-corto="{{ $cod }} · {{ $m[0] }}" data-s="{{ $cod }}" data-pais="{{ substr($cod, 0, 2) }}" data-busca="{{ $m[2] ?? '' }}" data-der="{{ $m[1] }}" @selected($p['moneda'] === $cod)>{{ $m[0] }}</option>@endforeach</optgroup>
@endforeach
                    </select>
                </label>
                <div class="pf-fila">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-reloj"/></svg></span>
                    <span class="pf-fila-txt"><strong>Zona horaria</strong><small id="pf-zona-hora">Para tus fechas, horas y avisos.</small></span>
                    <button type="button" id="pf-zona" class="pf-select bus-boton" aria-haspopup="dialog"><span class="sel-valor">{{ $p['zona'] ?? 'Automática' }}</span></button>
                </div>
            </div>
        </section>

        {{-- ---------- Cuenta ---------- --}}
        <section class="pf-panel" data-panel="cuenta" role="tabpanel" hidden>
            <div class="pf-bloque">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-descargar"/></svg>Tus datos</h2>
                <p class="pf-ayuda">Descarga todo lo que guardaste en la app (recordatorios, gym, deporte, comidas, dinero, música…) en un archivo. Tus contraseñas y llaves no se incluyen.</p>
                <div class="pf-pie inicio"><a class="pf-btn" href="/app/perfil/exportar" data-exportar download><svg aria-hidden="true"><use href="#i-descargar"/></svg><span>Descargar mis datos</span></a></div>
            </div>
            <div class="pf-bloque">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-candado"/></svg>Privacidad y términos</h2>
                <p class="pf-ayuda">Qué guardamos, para qué lo usamos y las reglas de la app.</p>
                <div class="pf-pie inicio"><a class="pf-btn" href="/privacidad" target="_blank" rel="noopener"><span>Política de privacidad</span></a><a class="pf-btn" href="/terminos" target="_blank" rel="noopener"><span>Términos de uso</span></a></div>
            </div>
            <div class="pf-bloque pf-peligro">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-alerta"/></svg>Borrar la cuenta</h2>
                <p class="pf-ayuda">Se borra tu cuenta con todo lo que tiene: recordatorios, entrenos, comidas, movimientos, canciones y fotos. No se puede deshacer.</p>
                <div class="pf-pie inicio"><button type="button" class="pf-btn peligro" data-abrir="dlg-borrar"><svg aria-hidden="true"><use href="#i-basura"/></svg><span>Borrar mi cuenta</span></button></div>
            </div>
        </section>
    </div>

    {{-- Cambios sin guardar (como en Discord) --}}
    <div class="pf-barra" id="pf-barra" role="region" aria-label="Cambios sin guardar" hidden>
        <span><b class="largo">¡Cuidado! Tienes cambios sin guardar.</b><b class="corto">Sin guardar</b></span>
        <button type="button" class="pf-btn chico fantasma" data-deshacer>Deshacer</button>
        <button type="submit" form="pf-form" class="pf-btn chico principal" data-guardar>Guardar<span class="largo">&nbsp;cambios</span></button>
    </div>

    {{-- ================= Diálogos ================= --}}
    <dialog class="pf-dlg" id="dlg-foto" aria-labelledby="dlg-foto-t">
        <div class="pf-dlg-cuerpo">
            <div class="pf-dlg-cab"><h2 id="dlg-foto-t">Foto de perfil</h2><button type="button" class="pf-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></div>
            {{-- Paso 1: elegir --}}
            <div class="pf-foto-menu" data-paso="menu">
                <div class="pf-foto-grande" id="pf-foto-grande"></div>
                <label class="pf-btn principal"><svg aria-hidden="true"><use href="#i-camara"/></svg><span>Subir una foto</span><input type="file" id="pf-foto-archivo" accept="image/jpeg,image/png,image/webp" hidden></label>
                <button type="button" class="pf-btn" data-foto-google hidden><span>Usar la foto de Google</span></button>
                <button type="button" class="pf-btn peligro-suave" data-foto-quitar hidden><svg aria-hidden="true"><use href="#i-basura"/></svg><span>Quitar foto</span></button>
            </div>
            {{-- Paso 2: recortar --}}
            <div class="pf-recorte" data-paso="recorte" hidden>
                <div class="pf-recorte-caja" id="pf-recorte"><canvas width="640" height="640"></canvas><i aria-hidden="true"></i></div>
                <label class="pf-zoom"><svg aria-hidden="true"><use href="#i-menos"/></svg><input type="range" id="pf-zoom" min="1" max="4" step="0.01" value="1" aria-label="Acercar"><svg aria-hidden="true"><use href="#i-sumar"/></svg></label>
                <p class="pf-ayuda centro">Arrastra para acomodarla.</p>
                <p class="pf-error" data-error hidden></p>
                <div class="pf-pie">
                    <button type="button" class="pf-btn" data-foto-volver>Volver</button>
                    <button type="button" class="pf-btn principal" data-foto-guardar><svg aria-hidden="true"><use href="#i-chulo"/></svg><span>Usar esta foto</span></button>
                </div>
            </div>
        </div>
    </dialog>

    <dialog class="pf-dlg chico" id="dlg-correo" aria-labelledby="dlg-correo-t">
        <form autocomplete="off" novalidate>
            <div class="pf-dlg-cab"><h2 id="dlg-correo-t">Cambiar correo</h2><button type="button" class="pf-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></div>
            <p class="pf-ayuda" data-sin-clave hidden>Tu cuenta entra solo con Google. Primero crea una contraseña en Seguridad para poder cambiar el correo.</p>
            <div class="pf-campos" data-con-clave>
                <label class="pf-campo"><span class="pf-eti">Correo nuevo</span><input type="email" name="correo" required autocomplete="email" inputmode="email"></label>
                <label class="pf-campo"><span class="pf-eti">Tu contraseña</span><span class="pf-clave"><input type="password" name="contrasena" required autocomplete="current-password"><button type="button" class="pf-ver" aria-label="Mostrar contraseña"><svg aria-hidden="true"><use href="#i-ojo"/></svg></button></span></label>
            </div>
            <p class="pf-error" data-error hidden></p>
            <div class="pf-pie">
                <button type="button" class="pf-btn" data-cerrar>Cancelar</button>
                <button type="submit" class="pf-btn principal" data-con-clave>Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="pf-dlg chico" id="dlg-clave" aria-labelledby="dlg-clave-t">
        <form autocomplete="off" novalidate>
            <div class="pf-dlg-cab"><h2 id="dlg-clave-t">Contraseña</h2><button type="button" class="pf-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></div>
            <p class="pf-ayuda" data-crear hidden>Entras con Google. Crea una contraseña para poder entrar también con tu correo o tu @usuario.</p>
            <label class="pf-campo" data-actual><span class="pf-eti">Contraseña actual</span><span class="pf-clave"><input type="password" name="actual" autocomplete="current-password"><button type="button" class="pf-ver" aria-label="Mostrar contraseña"><svg aria-hidden="true"><use href="#i-ojo"/></svg></button></span></label>
            <label class="pf-campo"><span class="pf-eti">Contraseña nueva</span><span class="pf-clave"><input type="password" name="nueva" minlength="8" required autocomplete="new-password"><button type="button" class="pf-ver" aria-label="Mostrar contraseña"><svg aria-hidden="true"><use href="#i-ojo"/></svg></button></span></label>
            <div class="pf-fuerza" id="pf-fuerza" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            <small class="pf-ayuda" id="pf-fuerza-txt">Mínimo 8 caracteres.</small>
            <label class="pf-campo"><span class="pf-eti">Repite la nueva</span><span class="pf-clave"><input type="password" name="nueva_confirmation" required autocomplete="new-password"><button type="button" class="pf-ver" aria-label="Mostrar contraseña"><svg aria-hidden="true"><use href="#i-ojo"/></svg></button></span></label>
            <p class="pf-ayuda">Se cerrará la sesión en tus otros dispositivos.</p>
            <p class="pf-error" data-error hidden></p>
            <div class="pf-pie">
                <button type="button" class="pf-btn" data-cerrar>Cancelar</button>
                <button type="submit" class="pf-btn principal">Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="pf-dlg chico" id="dlg-borrar" aria-labelledby="dlg-borrar-t">
        <form autocomplete="off" novalidate>
            <div class="pf-dlg-cab"><h2 id="dlg-borrar-t" class="rojo">Borrar la cuenta</h2><button type="button" class="pf-x" data-cerrar aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button></div>
            <p class="pf-ayuda">Esto borra <strong>todo</strong> para siempre. Si quieres guardar una copia, primero descarga tus datos.</p>
            <label class="pf-campo"><span class="pf-eti">Escribe BORRAR</span><input type="text" name="confirmar" autocapitalize="characters" spellcheck="false" placeholder="BORRAR"></label>
            <label class="pf-campo" data-actual><span class="pf-eti">Tu contraseña</span><span class="pf-clave"><input type="password" name="contrasena" autocomplete="current-password"><button type="button" class="pf-ver" aria-label="Mostrar contraseña"><svg aria-hidden="true"><use href="#i-ojo"/></svg></button></span></label>
            <p class="pf-error" data-error hidden></p>
            <div class="pf-pie">
                <button type="button" class="pf-btn" data-cerrar>Cancelar</button>
                <button type="submit" class="pf-btn peligro" disabled>Borrar para siempre</button>
            </div>
        </form>
    </dialog>
</div>

<script type="application/json" id="datos-pf">@json(['perfil' => $p, 'zonas' => \App\Support\Zona::lista()])</script>
<script type="application/json" id="datos-avisos">@json(['clave' => \App\Support\Push::clavePublica(), 'rutinas' => $rutinasConHora])</script>
@endsection

@push('scripts')
    <script src="@v('/js/buscador.js')" defer></script>
    <script src="@v('/js/perfil.js')" defer></script>
    <script src="@v('/js/avisos.js')" defer></script>
@endpush
