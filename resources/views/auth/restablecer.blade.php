@extends('layouts.auth')

@section('title', 'Contraseña nueva')
@section('eyebrow', 'Recuperar acceso')
@section('heading', 'Crea una contraseña nueva')
@section('sub')Si hay una cuenta con <strong class="auth-correo">{{ $correo }}</strong>, le llegará un código. Puede tardar un minuto; revisa también el spam.@endsection

@section('content')
    <form method="POST" action="/app/restablecer" class="auth-form" novalidate>
        @csrf
        <input type="hidden" name="email" value="{{ $correo }}">

        @include('auth._codigo')

        <label class="field">
            <span class="field-label">Contraseña nueva</span>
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
                <input type="password" name="password_confirmation" autocomplete="new-password" placeholder="Otra vez" required>
            </span>
        </label>

        <button type="submit" class="btn-primary">
            <span>Guardar y entrar</span>
            <svg aria-hidden="true"><use href="#i-arrow"/></svg>
        </button>
    </form>

    <form method="POST" action="/app/olvide" class="auth-switch">
        @csrf
        <input type="hidden" name="email" value="{{ $correo }}">
        ¿No te llegó? <button type="submit" class="auth-enlace">Enviar otro</button> o <a href="/app/olvide">cambiar el correo</a>
    </form>
@endsection
