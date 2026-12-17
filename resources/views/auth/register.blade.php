@extends('layouts.auth')

@section('title', 'Crear cuenta')
@section('heading', 'Empieza tu noche')
@section('sub', 'Crea tu cuenta para guardar tu progreso en todos tus dispositivos.')

@section('content')
    <form method="POST" action="/app/registro" class="auth-form" novalidate>
        @csrf

        <label class="field">
            <span>¿Cómo te llamas?</span>
            <input type="text" name="name" value="{{ old('name') }}" autocomplete="given-name" maxlength="60"
                   autofocus required @error('name') aria-invalid="true" @enderror>
            @error('name') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span>Correo</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" inputmode="email"
                   required @error('email') aria-invalid="true" @enderror>
            @error('email') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span>Contraseña</span>
            <span class="password">
                <input type="password" name="password" autocomplete="new-password" minlength="8" required
                       @error('password') aria-invalid="true" @enderror>
                <button type="button" class="ver" data-ver aria-label="Mostrar contraseña">Ver</button>
            </span>
            @error('password')
                <small class="field-error">{{ $message }}</small>
            @else
                <small class="field-hint">Mínimo 8 caracteres.</small>
            @enderror
        </label>

        <label class="field">
            <span>Repite la contraseña</span>
            <input type="password" name="password_confirmation" autocomplete="new-password" required>
        </label>

        <button type="submit" class="btn-primary">Crear cuenta</button>
    </form>

    <p class="auth-switch">¿Ya tienes cuenta? <a href="/app/entrar">Entra</a></p>
@endsection
