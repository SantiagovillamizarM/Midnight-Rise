@extends('layouts.app')

@php
    use App\Support\Gym;
    use App\Support\GymPerfil;

    $v = fn ($campo, $actual) => old($campo, $actual);
    $limites = old('limitaciones', $user->gym_limits ?? []);

    // Pasos del asistente: [clave, título, campos que valida]
    $pasos = [
        ['sobre-ti', 'Sobre ti', ['nacimiento', 'sexo']],
        ['cuerpo', 'Tu cuerpo', ['altura', 'peso']],
        ['nivel', 'Tu experiencia', ['nivel']],
        ['objetivo', 'Tu objetivo', ['objetivo']],
        ['tiempo', 'Tu tiempo', ['dias', 'minutos']],
        ['salud', 'Tu salud', ['limitaciones', 'limitaciones.*']],
    ];
    // Si volvió con errores, abre el primer paso que tiene uno
    $inicio = 0;
    foreach ($pasos as $i => $p) {
        if ($errors->hasAny($p[2])) { $inicio = $i; break; }
    }
    $error = fn ($campo) => $errors->first($campo);
@endphp

@section('title', $primeraVez ? 'Tu perfil del gym' : 'Editar perfil del gym')

@push('styles')
    <link rel="stylesheet" href="@v('/css/gym.css')">
    <script src="@v('/js/gym-perfil.js')" defer></script>
    <script src="@v('/js/nox.js')" defer></script>
@endpush

@section('content')
    @unless ($primeraVez)
        <a href="/app/gym" class="volver"><svg aria-hidden="true"><use href="#i-volver"/></svg> Gym</a>
    @endunless

    {{-- Nox se presenta antes del formulario (la primera vez; sin JavaScript se ve el formulario directo) --}}
    @php($conIntro = $primeraVez && ! $errors->any())
    @if ($conIntro)
        <section class="nox-intro" id="nox-intro" aria-label="Nox, tu compañero de entreno"
                 data-nombre="{{ \Illuminate\Support\Str::of($user->name)->trim()->explode(' ')->first() }}">
            <div class="nox-escena">
                <div class="nox-aura" aria-hidden="true"><i></i><i></i><i></i></div>
                @include('partials.nox', ['clase' => 'nox-grande'])
            </div>
            <div class="nox-globo">
                <p class="nox-quien"><span class="nox-punto"></span>NOX <small>· tu compañero de entreno</small></p>
                <p class="nox-texto" id="nox-texto" aria-live="polite"></p>
                <div class="nox-pie">
                    <span class="nox-pasos" id="nox-pasos" aria-hidden="true"></span>
                    <button type="button" class="nox-saltar" id="nox-saltar">Saltar</button>
                    <button type="button" class="nox-seguir" id="nox-seguir">Siguiente <svg aria-hidden="true"><use href="#i-flecha"/></svg></button>
                </div>
            </div>
        </section>
    @endif

    <div class="pf-contenido @if ($conIntro) pf-esperando @endif" id="pf-contenido">
    <header class="cabeza pf-cabeza">
        <p class="eyebrow"><span class="pulso"></span>{{ $primeraVez ? 'Antes de empezar' : 'Perfil del gym' }}</p>
        <h1>{{ $primeraVez ? 'Cuéntanos de ti' : 'Tu perfil' }}</h1>
        <p class="sub">
            Con tu edad, tu cuerpo, tu experiencia y tu objetivo, los consejos, las alertas y las sugerencias de peso se ajustan a ti.
            Solo lo ves tú.
        </p>
    </header>

    @if ($errors->any())
        <p class="aviso" role="alert">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="/app/gym/perfil" class="pf campos" id="pf" data-inicio="{{ $inicio }}" novalidate>
        @csrf
        @method('PUT')

        <div class="pf-progreso" aria-hidden="true">
            <div class="pf-barra"><span id="pf-barra"></span></div>
            <ol class="pf-puntos">
                @foreach ($pasos as $i => $p)
                    <li data-ir="{{ $i }}"><span>{{ $i + 1 }}</span><small>{{ $p[1] }}</small></li>
                @endforeach
            </ol>
        </div>

        {{-- Nox comenta cada paso (lo cambia nox.js) --}}
        <div class="nox-mini" id="nox-mini">
            @include('partials.nox', ['clase' => 'nox-chico'])
            <p id="nox-dice" aria-live="polite"></p>
            @if ($conIntro)
                <button type="button" class="nox-repetir" id="nox-repetir" hidden>Ver a Nox otra vez</button>
            @endif
        </div>

        {{-- 1. Sobre ti --}}
        <fieldset class="pf-paso tarjeta" data-paso="0">
            <legend class="pf-titulo"><span class="pf-num">1/{{ count($pasos) }}</span>Sobre ti</legend>
            <p class="pf-por-que">Tu edad cambia mucho lo que es seguro: no se entrena igual a los 13 que a los 30 o a los 65.</p>

            <label class="r-campo">
                <span>Fecha de nacimiento</span>
                <input type="date" name="nacimiento" required
                       value="{{ $v('nacimiento', $user->gym_birthdate?->format('Y-m-d')) }}"
                       max="{{ $hoy->copy()->subYears(GymPerfil::EDAD_MIN)->format('Y-m-d') }}"
                       min="{{ $hoy->copy()->subYears(GymPerfil::EDAD_MAX)->format('Y-m-d') }}"
                       @if ($error('nacimiento')) aria-invalid="true" @endif>
                <small class="pf-dato" id="pf-edad" aria-live="polite"></small>
                @if ($error('nacimiento'))<small class="pf-error">{{ $error('nacimiento') }}</small>@endif
            </label>

            <fieldset class="r-campo">
                <legend>Sexo <small>(cambia algunos consejos de fuerza y nutrición)</small></legend>
                <div class="pf-chips">
                    @foreach (GymPerfil::SEXOS as $clave => $nombre)
                        <label class="pf-chip" style="--i: {{ $loop->index }}">
                            <input type="radio" name="sexo" value="{{ $clave }}" required @checked($v('sexo', $user->gym_sex) === $clave)>
                            <span>{{ $nombre }}</span>
                        </label>
                    @endforeach
                </div>
                @if ($error('sexo'))<small class="pf-error">{{ $error('sexo') }}</small>@endif
            </fieldset>
        </fieldset>

        {{-- 2. Cuerpo --}}
        <fieldset class="pf-paso tarjeta" data-paso="1">
            <legend class="pf-titulo"><span class="pf-num">2/{{ count($pasos) }}</span>Tu cuerpo</legend>
            <p class="pf-por-que">Tu peso sirve para saber cuánto es "mucho" en cada ejercicio. Queda anotado en tu registro de peso corporal.</p>

            <div class="pf-par">
                <label class="r-campo">
                    <span>Altura <small>(cm)</small></span>
                    <input type="number" name="altura" inputmode="numeric" min="100" max="230" required placeholder="Ej: 172"
                           value="{{ $v('altura', $user->gym_height) }}" @if ($error('altura')) aria-invalid="true" @endif>
                    @if ($error('altura'))<small class="pf-error">{{ $error('altura') }}</small>@endif
                </label>
                <label class="r-campo">
                    <span>Peso <small>(kg)</small></span>
                    <input type="text" name="peso" inputmode="decimal" maxlength="6" required placeholder="Ej: 68,5" autocomplete="off"
                           value="{{ $v('peso', $peso !== null ? Gym::kg($peso) : '') }}" @if ($error('peso')) aria-invalid="true" @endif>
                    @if ($error('peso'))<small class="pf-error">{{ $error('peso') }}</small>@endif
                </label>
            </div>
            <p class="pf-dato" id="pf-imc" aria-live="polite"></p>
        </fieldset>

        {{-- 3. Experiencia --}}
        <fieldset class="pf-paso tarjeta" data-paso="2">
            <legend class="pf-titulo"><span class="pf-num">3/{{ count($pasos) }}</span>¿Cuánto llevas entrenando?</legend>
            <p class="pf-por-que">Así sabemos si cuidarte de subir el peso muy rápido o si ya puedes con más.</p>
            <div class="pf-cartas">
                @foreach (GymPerfil::NIVELES as $clave => [$nombre, $desc])
                    <label class="pf-carta" style="--i: {{ $loop->index }}">
                        <input type="radio" name="nivel" value="{{ $clave }}" required @checked($v('nivel', $user->gym_level) === $clave)>
                        <span class="pf-nivel" data-n="{{ $loop->index + 1 }}" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                        <strong>{{ $nombre }}</strong>
                        <small>{{ $desc }}</small>
                    </label>
                @endforeach
            </div>
            @if ($error('nivel'))<small class="pf-error">{{ $error('nivel') }}</small>@endif
        </fieldset>

        {{-- 4. Objetivo --}}
        <fieldset class="pf-paso tarjeta" data-paso="3">
            <legend class="pf-titulo"><span class="pf-num">4/{{ count($pasos) }}</span>¿Qué quieres lograr?</legend>
            <p class="pf-por-que">Elige lo principal. Los consejos y las repeticiones recomendadas cambian según tu objetivo.</p>
            <div class="pf-cartas">
                @foreach (GymPerfil::OBJETIVOS as $clave => [$nombre, $desc])
                    <label class="pf-carta" style="--i: {{ $loop->index }}">
                        <input type="radio" name="objetivo" value="{{ $clave }}" required @checked($v('objetivo', $user->gym_objective) === $clave)>
                        <span class="icono" aria-hidden="true"><svg><use href="#{{ ['musculo' => 'i-pesa', 'fuerza' => 'i-trofeo', 'grasa' => 'i-llama', 'salud' => 'i-hoja', 'rendimiento' => 'i-rayo'][$clave] }}"/></svg></span>
                        <strong>{{ $nombre }}</strong>
                        <small>{{ $desc }}</small>
                    </label>
                @endforeach
            </div>
            @if ($error('objetivo'))<small class="pf-error">{{ $error('objetivo') }}</small>@endif
        </fieldset>

        {{-- 5. Tiempo --}}
        <fieldset class="pf-paso tarjeta" data-paso="4">
            <legend class="pf-titulo"><span class="pf-num">5/{{ count($pasos) }}</span>¿Cuánto tiempo tienes?</legend>
            <p class="pf-por-que">Los días por semana son tu meta para la racha (la puedes cambiar después en el calendario).</p>

            <fieldset class="r-campo">
                <legend>Días por semana</legend>
                <div class="pf-chips pf-dias">
                    @foreach (range(1, 7) as $n)
                        <label class="pf-chip" style="--i: {{ $loop->index }}">
                            <input type="radio" name="dias" value="{{ $n }}" required @checked((int) $v('dias', $user->gym_goal ?? 3) === $n)>
                            <span>{{ $n }}</span>
                        </label>
                    @endforeach
                </div>
                @if ($error('dias'))<small class="pf-error">{{ $error('dias') }}</small>@endif
            </fieldset>

            <fieldset class="r-campo">
                <legend>Minutos por entreno</legend>
                <div class="pf-chips">
                    @foreach (GymPerfil::MINUTOS as $m)
                        <label class="pf-chip" style="--i: {{ $loop->index }}">
                            <input type="radio" name="minutos" value="{{ $m }}" required @checked((int) $v('minutos', $user->gym_minutes ?? 60) === $m)>
                            <span>{{ $m === 90 ? '90+' : $m }} min</span>
                        </label>
                    @endforeach
                </div>
                @if ($error('minutos'))<small class="pf-error">{{ $error('minutos') }}</small>@endif
            </fieldset>
        </fieldset>

        {{-- 6. Salud --}}
        <fieldset class="pf-paso tarjeta" data-paso="5">
            <legend class="pf-titulo"><span class="pf-num">6/{{ count($pasos) }}</span>¿Algo que debamos cuidar?</legend>
            <p class="pf-por-que">Opcional. Si marcas una zona, te avisaremos cuando un ejercicio la cargue y te daremos alternativas. Esto no reemplaza a un médico.</p>
            <div class="pf-chips pf-salud">
                @foreach (GymPerfil::LIMITACIONES as $clave => $nombre)
                    <label class="pf-chip" style="--i: {{ $loop->index }}" @if ($clave === 'embarazo') data-solo="mujer" @endif>
                        <input type="checkbox" name="limitaciones[]" value="{{ $clave }}" @checked(in_array($clave, $limites, true))>
                        <span>{{ $nombre }}</span>
                    </label>
                @endforeach
            </div>
            @if ($error('limitaciones') || $error('limitaciones.*'))<small class="pf-error">{{ $error('limitaciones') ?: $error('limitaciones.*') }}</small>@endif
            <p class="pf-dato pf-nada">¿Nada? Perfecto, deja todo sin marcar.</p>
        </fieldset>

        <div class="pf-acciones">
            <button type="button" class="pf-atras" id="pf-atras" hidden>
                <svg aria-hidden="true"><use href="#i-volver"/></svg> Atrás
            </button>
            <button type="button" class="g-boton pf-siguiente" id="pf-siguiente" hidden>
                Siguiente <svg aria-hidden="true"><use href="#i-flecha"/></svg>
            </button>
            <button type="submit" class="g-boton pf-guardar" id="pf-guardar">
                {{ $primeraVez ? 'Listo, a entrenar' : 'Guardar cambios' }} <svg aria-hidden="true"><use href="#i-check"/></svg>
            </button>
        </div>
    </form>
    </div>
@endsection
