<!DOCTYPE html>
<html lang="es">
<head>
    @include('partials.solo-instalada')
    @include('partials.pwa-head')
    <title>Mis tareas — {{ \App\Support\Pwa::nombre() }}</title>
</head>
<body class="app">

    <header class="app-bar">
        <div>
            <p class="hola">Hola, {{ auth()->user()->name }}</p>
            <h1>Mis tareas</h1>
        </div>
        <div class="app-bar-end">
            <span id="counter" class="counter"></span>
            <form method="POST" action="/app/salir">
                @csrf
                <button type="submit" class="salir">Cerrar sesión</button>
            </form>
        </div>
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

    <script src="@v('/js/tasks.js')"></script>
</body>
</html>
