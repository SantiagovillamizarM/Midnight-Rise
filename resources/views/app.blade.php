<!DOCTYPE html>
<html lang="es">
<head>
    {{-- La app solo funciona instalada: si se abre en una pestaña normal, vuelve a la landing --}}
    <script>
        if (!(matchMedia('(display-mode: standalone), (display-mode: fullscreen), (display-mode: minimal-ui), (display-mode: window-controls-overlay)').matches || navigator.standalone === true)) {
            location.replace('/#como-instalar');
        }
    </script>
    @include('partials.pwa-head')
    <title>Mis tareas — {{ config('app.name') }}</title>
</head>
<body class="app">

    <header class="app-bar">
        <h1>Mis tareas</h1>
        <span id="counter" class="counter"></span>
    </header>

    <main class="app-main">
        <form id="task-form" class="task-form" autocomplete="off">
            <input id="task-input" type="text" placeholder="¿Qué tienes que hacer?" maxlength="255" required>
            <button class="btn btn-primary" type="submit" aria-label="Agregar">＋</button>
        </form>

        <p id="status" class="status" hidden></p>

        <ul id="task-list" class="task-list"></ul>

        <p id="empty" class="empty" hidden>No tienes tareas. ¡Agrega la primera! ✨</p>
    </main>

    <script src="/js/tasks.js?v=1"></script>
</body>
</html>
