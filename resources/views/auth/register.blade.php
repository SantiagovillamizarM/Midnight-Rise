@extends('layouts.auth')

@section('title', 'Crear cuenta')
@section('eyebrow', '23:59 · Nueva cuenta')
@section('heading', 'Empieza tu noche')
@section('sub', 'Crea tu cuenta para guardar tu progreso en todos tus dispositivos.')

@section('content')
    @include('auth._google')

    <form method="POST" action="/app/registro" class="auth-form" novalidate>
        @csrf

        <label class="field">
            <span class="field-label">¿Cómo te llamas?</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-user"/></svg>
                <input type="text" name="name" value="{{ old('name') }}" autocomplete="given-name" maxlength="60"
                       placeholder="Tu nombre" autofocus required @error('name') aria-invalid="true" @enderror>
            </span>
            @error('name') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span class="field-label">Correo</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-mail"/></svg>
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" inputmode="email"
                       placeholder="tu@correo.com" required @error('email') aria-invalid="true" @enderror>
            </span>
            @error('email') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span class="field-label">Contraseña</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-lock"/></svg>
                <input type="password" name="password" autocomplete="new-password" minlength="8"
                       placeholder="Mínimo 8 caracteres" required @error('password') aria-invalid="true" @enderror>
                <button type="button" class="ver" data-ver aria-label="Mostrar contraseña">
                    <svg aria-hidden="true"><use href="#i-eye"/></svg>
                </button>
            </span>
            @error('password') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span class="field-label">Repite la contraseña</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-lock"/></svg>
                <input type="password" name="password_confirmation" autocomplete="new-password"
                       placeholder="Otra vez, para estar seguros" required>
            </span>
        </label>

        <button type="submit" class="btn-primary">
            <span>Crear cuenta</span>
            <svg aria-hidden="true"><use href="#i-arrow"/></svg>
        </button>
    </form>

    <p class="auth-legal">Al crear tu cuenta, también con Google, aceptas los <a href="/terminos" target="_blank" rel="noopener">términos</a> y autorizas el uso de tus datos según la <a href="/privacidad" target="_blank" rel="noopener">política de privacidad</a>.</p>

    <p class="auth-switch">¿Ya tienes cuenta? <a href="/app/entrar">Entra</a></p>
@endsection
