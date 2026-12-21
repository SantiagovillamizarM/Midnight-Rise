<!DOCTYPE html>
<html lang="es">
<head>
    @include('partials.solo-instalada')
    @include('partials.pwa-head', ['themeColor' => '#000000'])
    <title>@yield('title') — {{ \App\Support\Pwa::nombre() }}</title>
    <link rel="stylesheet" href="@v('/css/auth.css')">
</head>
<body class="auth">
    <main class="auth-card">
        {{-- Luna con brillo --}}
        <svg class="auth-moon" viewBox="0 0 400 400" aria-hidden="true">
            <defs>
                <radialGradient id="auth-luz" cx="35%" cy="55%" r="70%">
                    <stop offset="0" stop-color="#ffffff"/>
                    <stop offset="1" stop-color="#d9dbe0"/>
                </radialGradient>
                <mask id="auth-creciente">
                    <rect width="400" height="400" fill="#000"/>
                    <circle cx="200" cy="200" r="130" fill="#fff"/>
                    <circle cx="254" cy="171" r="114" fill="#000"/>
                </mask>
            </defs>
            <rect width="400" height="400" fill="url(#auth-luz)" mask="url(#auth-creciente)"/>
            <path fill="#fff" d="M290 120Q290 141 311 141Q290 141 290 162Q290 141 269 141Q290 141 290 120Z"/>
            <path fill="#fff" d="M325 225Q325 237 337 237Q325 237 325 249Q325 237 313 237Q325 237 325 225Z"/>
        </svg>

        <h1>@yield('heading')</h1>
        <p class="auth-sub">@yield('sub')</p>

        @yield('content')
    </main>

    <script src="@v('/js/auth.js')"></script>
</body>
</html>
