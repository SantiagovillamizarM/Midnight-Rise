@extends('layouts.app')

@section('title', 'Mi perfil')

@push('styles')
    <link rel="stylesheet" href="@v('/css/recordatorios.css')">
    <link rel="stylesheet" href="@v('/css/perfil.css')">
@endpush

@php($p = $datosPerfil)

@section('content')
<div class="pf rc" style="--portada: {{ \App\Support\Perfil::PORTADAS[$p['portada']][1] }}">
    {{-- ================= Portada, foto y nombre ================= --}}
    <section class="pf-cabeza">
        <div class="pf-portada" id="pf-portada" aria-hidden="true">
            <i class="pf-estrellas"></i>
            <button type="button" class="pf-portada-btn" data-ir="perfil" data-enfocar="portada"><svg aria-hidden="true"><use href="#i-pincel"/></svg><span>Portada</span></button>
        </div>
        <div class="pf-yo">
            <button type="button" class="pf-foto" id="pf-foto" data-abrir-foto aria-label="Cambiar la foto de perfil">
                <b>{{ $p['inicial'] }}</b>
                @if ($p['foto']) <img src="{{ $p['foto'] }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()"> @endif
                <span class="pf-foto-cam"><svg aria-hidden="true"><use href="#i-camara"/></svg></span>
            </button>
            <div class="pf-yo-txt">
                <h1 id="pf-nombre">{{ $p['nombre'] }}</h1>
                <p class="pf-arroba" id="pf-arroba">{{ $p['usuario'] ? '@'.$p['usuario'] : 'Sin nombre de usuario' }}</p>
                <p class="pf-bio" id="pf-bio" @unless ($p['bio']) hidden @endunless>{{ $p['bio'] }}</p>
                <p class="pf-desde" id="pf-desde"></p>
            </div>
        </div>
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
        {{-- ---------- Perfil ---------- --}}
        <section class="pf-panel" data-panel="perfil" role="tabpanel">
            <form class="pf-bloque" id="pf-form" autocomplete="off" novalidate>
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-persona"/></svg>Cómo te ven</h2>
                <label class="pf-campo">
                    <span class="pf-eti">Nombre</span>
                    <input type="text" name="nombre" maxlength="60" required value="{{ $p['nombre'] }}" autocomplete="name">
                </label>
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
                <label class="pf-campo">
                    <span class="pf-eti">Frase <small class="pf-contador" id="pf-bio-n">0/160</small></span>
                    <textarea name="bio" maxlength="160" rows="2" placeholder="Algo corto sobre ti o lo que estás logrando">{{ $p['bio'] }}</textarea>
                </label>
                <fieldset class="pf-campo pf-portadas" id="pf-portadas">
                    <legend class="pf-eti">Portada</legend>
                    <div>
                        @foreach (\App\Support\Perfil::PORTADAS as $clave => [$nombre, $css])
                            <label style="--c: {{ $css }}" title="{{ $nombre }}">
                                <input type="radio" name="portada" value="{{ $clave }}" @checked($p['portada'] === $clave)>
                                <span><svg aria-hidden="true"><use href="#i-chulo"/></svg></span>
                                <small>{{ $nombre }}</small>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <p class="pf-error" data-error hidden></p>
                <div class="pf-pie">
                    <button type="button" class="pf-btn" data-deshacer hidden>Deshacer</button>
                    <button type="submit" class="pf-btn principal" data-guardar disabled><svg aria-hidden="true"><use href="#i-chulo"/></svg><span>Guardar cambios</span></button>
                </div>
            </form>
        </section>

        {{-- ---------- Seguridad ---------- --}}
        <section class="pf-panel" data-panel="seguridad" role="tabpanel" hidden>
            <div class="pf-bloque">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-candado"/></svg>Entrar a tu cuenta</h2>
                <div class="pf-fila">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-correo"/></svg></span>
                    <span class="pf-fila-txt"><strong>Correo</strong><small id="pf-correo">{{ $p['correo'] }}</small></span>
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
                    <span class="pf-fila-txt"><strong>Moneda</strong><small>La que usas en Dinero.</small></span>
                    <select id="pf-moneda" class="pf-select">
                        @foreach (\App\Support\Dinero::MONEDAS as $cod => $nombre)
                            <option value="{{ $cod }}" @selected($p['moneda'] === $cod)>{{ $cod }} · {{ $nombre }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="pf-fila">
                    <span class="pf-fila-ic"><svg aria-hidden="true"><use href="#i-reloj"/></svg></span>
                    <span class="pf-fila-txt"><strong>Zona horaria</strong><small id="pf-zona">{{ \App\Support\Zona::actual() }}</small></span>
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
            <div class="pf-bloque pf-peligro">
                <h2 class="pf-titulo"><svg aria-hidden="true"><use href="#i-alerta"/></svg>Borrar la cuenta</h2>
                <p class="pf-ayuda">Se borra tu cuenta con todo lo que tiene: recordatorios, entrenos, comidas, movimientos, canciones y fotos. No se puede deshacer.</p>
                <div class="pf-pie inicio"><button type="button" class="pf-btn peligro" data-abrir="dlg-borrar"><svg aria-hidden="true"><use href="#i-basura"/></svg><span>Borrar mi cuenta</span></button></div>
            </div>
        </section>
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

<script type="application/json" id="datos-pf">@json(['perfil' => $p, 'portadas' => collect(\App\Support\Perfil::PORTADAS)->map(fn ($x) => $x[1])])</script>
<script type="application/json" id="datos-avisos">@json(['clave' => \App\Support\Push::clavePublica(), 'rutinas' => $rutinasConHora])</script>
@endsection

@push('scripts')
    <script src="@v('/js/perfil.js')" defer></script>
    <script src="@v('/js/avisos.js')" defer></script>
@endpush
