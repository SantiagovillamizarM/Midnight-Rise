@extends('layouts.auth')

@section('title', 'Entrar')
@section('heading', 'Bienvenido de vuelta')
@section('sub', 'Entra para continuar tu protocolo.')

@section('content')
    <form method="POST" action="/app/entrar" class="auth-form" novalidate>
        @csrf

        <label class="field">
            <span>Correo</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" inputmode="email"
                   autofocus required @error('email') aria-invalid="true" @enderror>
            @error('email') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="field">
            <span>Contraseña</span>
            <span class="password">
                <input type="password" name="password" autocomplete="current-password" required
                       @error('password') aria-invalid="true" @enderror>
                <button type="button" class="ver" data-ver aria-label="Mostrar contraseña">Ver</button>
            </span>
            @error('password') <small class="field-error">{{ $message }}</small> @enderror
        </label>

        <label class="recordar">
            <input type="checkbox" name="remember" value="1" checked>
            <span>Mantener la sesión iniciada</span>
        </label>

        <button type="submit" class="btn-primary">Entrar</button>
    </form>

    <p class="auth-switch">¿Aún no tienes cuenta? <a href="/app/registro">Crea una</a></p>
@endsection
