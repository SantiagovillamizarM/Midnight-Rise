<!DOCTYPE html>
<html lang="es">
<head>
    @include('partials.pwa-head', ['themeColor' => '#000000'])
    <title>@yield('title') — {{ config('app.name') }}</title>
    <meta name="description" content="@yield('descripcion')">
    <link rel="stylesheet" href="@v('/css/legal.css')">
    <link rel="stylesheet" href="@v('/css/scroll.css')">
</head>
<body class="legal">
    <header class="lg-cab">
        <a href="/" class="lg-marca"><img src="/logo.svg" alt="" width="26" height="26"><span>{{ config('app.name') }}</span></a>
        <nav class="lg-pestanas" aria-label="Documentos">
            <a href="/privacidad" @if (request()->is('privacidad')) aria-current="page" @endif>Privacidad</a>
            <a href="/terminos" @if (request()->is('terminos')) aria-current="page" @endif>Términos</a>
        </nav>
    </header>

    <main class="lg-hoja">
        <p class="lg-fecha">Última actualización: {{ config('legal.actualizado') }}</p>
        <h1>@yield('title')</h1>
        @yield('content')
    </main>

    <footer class="lg-pie">© {{ date('Y') }} {{ config('app.name') }} · Hecho de noche</footer>
</body>
</html>
