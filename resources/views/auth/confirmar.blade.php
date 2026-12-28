@extends('layouts.auth')

@section('title', 'Confirmar correo')
@section('eyebrow', 'Tu cuenta')
@section('heading', 'Confirma tu correo')
@section('sub')Te enviamos un código a <strong class="auth-correo">{{ $correo }}</strong>. Así podrás recuperar tu cuenta si olvidas la contraseña. Revisa también el spam.@endsection

@section('content')
    <form method="POST" action="/app/confirmar" class="auth-form" novalidate>
        @csrf

        @include('auth._codigo')

        <button type="submit" class="btn-primary">
            <span>Confirmar</span>
            <svg aria-hidden="true"><use href="#i-arrow"/></svg>
        </button>
    </form>

    <form method="POST" action="/app/confirmar/enviar" class="auth-switch">
        @csrf
        ¿No te llegó? <button type="submit" class="auth-enlace">Enviar otro</button> o <a href="/app">hacerlo después</a>
    </form>
@endsection
