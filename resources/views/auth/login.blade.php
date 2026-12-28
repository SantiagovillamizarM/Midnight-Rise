@extends('layouts.auth')

@section('title', 'Entrar')
@section('eyebrow', '00:00 · Acceso')
@section('heading', 'Bienvenido de vuelta')
@section('sub', 'Entra para continuar tu protocolo.')

@section('content')
    @include('auth._google')

    <form method="POST" action="/app/entrar" class="auth-form" novalidate>
        @csrf

        <label class="field">
            <span class="field-label">Correo o usuario</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-mail"/></svg>
                <input type="text" name="email" value="{{ old('email') }}" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false"
                       placeholder="tu@correo.com o @usuario" autofocus required @error('email') aria-invalid="true" @enderror>
            </span>
            @error('email') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span class="field-label">Contraseña</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-lock"/></svg>
                <input type="password" name="password" autocomplete="current-password" placeholder="••••••••"
                       required @error('password') aria-invalid="true" @enderror>
                <button type="button" class="ver" data-ver aria-label="Mostrar contraseña">
                    <svg aria-hidden="true"><use href="#i-eye"/></svg>
                </button>
            </span>
            @error('password') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <div class="auth-fila">
            <label class="recordar">
                <input type="checkbox" name="remember" value="1" checked>
                <span>Mantener la sesión</span>
            </label>
            @if (\App\Support\Correo::listo())
                <a href="/app/olvide" class="auth-olvide">Olvidé mi contraseña</a>
            @endif
        </div>

        <button type="submit" class="btn-primary">
            <span>Entrar</span>
            <svg aria-hidden="true"><use href="#i-arrow"/></svg>
        </button>
    </form>

    <p class="auth-legal">Si entras con Google por primera vez, se crea tu cuenta y aceptas los <a href="/terminos" target="_blank" rel="noopener">términos</a> y la <a href="/privacidad" target="_blank" rel="noopener">política de privacidad</a>.</p>

    <p class="auth-switch">¿Aún no tienes cuenta? <a href="/app/registro">Crea una</a></p>
@endsection
