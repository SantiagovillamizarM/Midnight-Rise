@extends('layouts.auth')

@section('title', 'Recuperar contraseña')
@section('eyebrow', 'Recuperar acceso')
@section('heading', '¿Olvidaste tu contraseña?')
@section('sub', 'Escribe el correo de tu cuenta y te enviamos un código para crear otra.')

@section('content')
    <form method="POST" action="/app/olvide" class="auth-form" novalidate>
        @csrf

        <label class="field">
            <span class="field-label">Correo</span>
            <span class="control">
                <svg class="control-icon" aria-hidden="true"><use href="#i-mail"/></svg>
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" inputmode="email"
                       placeholder="tu@correo.com" autofocus required @error('email') aria-invalid="true" @enderror>
            </span>
            @error('email') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <button type="submit" class="btn-primary">
            <span>Enviar código</span>
            <svg aria-hidden="true"><use href="#i-arrow"/></svg>
        </button>
    </form>

    <p class="auth-switch">¿Ya la recordaste? <a href="/app/entrar">Entra</a></p>
@endsection
