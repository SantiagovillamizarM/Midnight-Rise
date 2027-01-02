<?php

use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\AlimentacionController;
use App\Http\Controllers\CopiaController;
use App\Http\Controllers\DeporteController;
use App\Http\Controllers\DineroController;
use App\Http\Controllers\MusicaController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\AppController;
use App\Http\Controllers\Auth\ConfirmarCorreoController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RecuperarController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Gym\BodyWeightController;
use App\Http\Controllers\Gym\ExerciseController;
use App\Http\Controllers\Gym\ExportController;
use App\Http\Controllers\Gym\GymController;
use App\Http\Controllers\Gym\GymPerfilController;
use App\Http\Controllers\Gym\RoutineController;
use App\Http\Controllers\Gym\RoutineGroupController;
use App\Http\Controllers\Gym\WorkoutController;
use App\Http\Controllers\Gym\WorkoutEditController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskImagenController;
use App\Http\Controllers\TaskListController;
use App\Http\Controllers\TonoController;
use App\Http\Middleware\CambioUnico;
use App\Support\Modulos;
use App\Support\Pwa;
use App\Support\Tutoriales;
use Illuminate\Support\Facades\Route;

// Landing: presenta la app y tiene el botón "Instalar"
Route::view('/', 'landing')->name('landing');

// Textos legales: públicos, se leen sin cuenta (el contacto sale de config/legal.php)
Route::view('/privacidad', 'legal.privacidad')->name('privacidad');
Route::view('/terminos', 'legal.terminos')->name('terminos');

// Manifest de la app instalable. Se genera aquí (no es un archivo fijo) para que
// en la PC de desarrollo se llame "Midnight Rise (dev)" y no se confunda con la real.
Route::get('/manifest.json', fn () => response()->json([
    'name' => Pwa::nombre(),
    'short_name' => Pwa::nombre(),
    'description' => 'Tu protocolo para ser mejor cada día, en el celular y el PC.',
    'id' => '/app',
    'start_url' => '/app',
    'scope' => '/',
    'display' => 'standalone',
    'orientation' => 'any',
    'background_color' => '#000000',
    'theme_color' => '#000000',
    'lang' => 'es',
    'icons' => [
        ['src' => '/app-icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/app-icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/app-icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], 200, [
    'Content-Type' => 'application/manifest+json',
    // Casi nunca cambia: el navegador lo guarda un día en vez de pedirlo en cada visita
    'Cache-Control' => 'public, max-age=86400',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))->name('manifest');

// ===== App (lo que se abre al tocar el ícono instalado) =====

// Cuentas: solo para quien NO ha iniciado sesión
Route::middleware('guest')->prefix('app')->group(function () {
    Route::get('/entrar', [LoginController::class, 'create'])->name('login');
    Route::post('/entrar', [LoginController::class, 'store']);

    Route::get('/registro', [RegisterController::class, 'create'])->name('register');
    Route::post('/registro', [RegisterController::class, 'store'])->middleware('throttle:10,1');

    // Recuperar la contraseña con un código al correo
    Route::get('/olvide', [RecuperarController::class, 'create']);
    Route::post('/olvide', [RecuperarController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/restablecer', [RecuperarController::class, 'edit']);
    Route::post('/restablecer', [RecuperarController::class, 'update'])->middleware('throttle:10,1');

    // Entrar con Google
    Route::get('/google', [GoogleController::class, 'redirect'])->name('google')->middleware('throttle:20,1');
    Route::get('/google/vuelta', [GoogleController::class, 'callback'])->middleware('throttle:20,1');
});

// Botones de la notificación (desde el service worker): URL firmada, sin sesión ni CSRF
Route::middleware(['signed:relative', 'throttle:30,1'])->prefix('avisos/{task}')->group(function () {
    Route::post('/hecho', [PushController::class, 'hecho'])->name('avisos.hecho');
    Route::post('/posponer/{cuanto}', [PushController::class, 'posponer'])->name('avisos.posponer');
});

// Todo lo demás de la app exige sesión iniciada (CambioUnico: lo hecho sin internet no se repite al subirlo)
Route::middleware(['auth', CambioUnico::class])->group(function () {
    Route::get('/app', [AppController::class, 'inicio'])->name('app');
    Route::post('/app/salir', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/app/confirmar', [ConfirmarCorreoController::class, 'create']);
    Route::post('/app/confirmar', [ConfirmarCorreoController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/app/confirmar/enviar', [ConfirmarCorreoController::class, 'enviar'])->middleware('throttle:10,1');

    // Módulos (la lista está en App\Support\Modulos)
    Route::get('/app/recordatorios', [AppController::class, 'recordatorios'])->name('recordatorios');
    Route::get('/app/calendario', [CalendarioController::class, 'index'])->name('calendario');
    Route::get('/app/deporte', [DeporteController::class, 'index'])->name('deporte');
    Route::get('/app/alimentacion', [AlimentacionController::class, 'index'])->name('alimentacion');
    Route::get('/app/dinero', [DineroController::class, 'index'])->name('dinero');
    Route::get('/app/musica', [MusicaController::class, 'index'])->name('musica');
    Route::get('/app/perfil', [PerfilController::class, 'index'])->name('perfil');
    Route::get('/app/perfil/foto', [PerfilController::class, 'foto']);
    Route::get('/app/perfil/portada', [PerfilController::class, 'portada']);
    Route::get('/app/perfil/exportar', [PerfilController::class, 'exportar'])->middleware('throttle:6,1');
    Route::get('/app/recordatorios/imagen/{task}/{nombre}', [TaskImagenController::class, 'show'])->where('nombre', '[A-Za-z0-9\-]+\.[a-z]+');

    // Gym
    Route::prefix('app/gym')->group(function () {
        Route::get('/', [GymController::class, 'index'])->name('gym');
        Route::get('/historial', [GymController::class, 'historial']);
        Route::get('/calendario', [GymController::class, 'calendario']);
        Route::put('/meta', [GymController::class, 'meta']);
        Route::get('/perfil', [GymPerfilController::class, 'edit']);
        Route::put('/perfil', [GymPerfilController::class, 'update']);
        Route::get('/exportar/series.csv', [ExportController::class, 'series']);
        Route::get('/exportar/peso.csv', [ExportController::class, 'peso']);
        Route::get('/peso', [BodyWeightController::class, 'index']);
        Route::post('/peso', [BodyWeightController::class, 'store']);
        Route::delete('/peso/{bodyWeight}', [BodyWeightController::class, 'destroy']);

        Route::get('/rutinas/nueva', [RoutineController::class, 'create']);
        Route::get('/rutinas/pegar', [RoutineController::class, 'pegar']);
        Route::post('/rutinas', [RoutineController::class, 'store']);
        Route::post('/rutinas/varias', [RoutineController::class, 'storeVarias']);
        Route::post('/rutinas/eliminar', [RoutineController::class, 'destroyVarias']);
        Route::post('/rutinas/mover', [RoutineController::class, 'mover']);
        Route::post('/grupos', [RoutineGroupController::class, 'store']);
        Route::put('/grupos/{grupo}', [RoutineGroupController::class, 'update'])->whereNumber('grupo');
        Route::delete('/grupos/{grupo}', [RoutineGroupController::class, 'destroy'])->whereNumber('grupo');
        Route::post('/grupos/{grupo}/activar', [RoutineGroupController::class, 'activar'])->whereNumber('grupo');
        Route::get('/rutinas/{routine}', [RoutineController::class, 'edit']);
        Route::put('/rutinas/{routine}', [RoutineController::class, 'update']);
        Route::delete('/rutinas/{routine}', [RoutineController::class, 'destroy']);

        // Entreno en vivo (funciona sin internet: se sube entero con /sincronizar)
        Route::get('/en-vivo', [WorkoutController::class, 'vivo']);
        Route::put('/sincronizar', [WorkoutController::class, 'sincronizar']);
        Route::get('/token', [WorkoutController::class, 'token']);

        Route::post('/entrenos', [WorkoutController::class, 'store']);
        Route::get('/entrenos/{workout}', [WorkoutController::class, 'show']);
        Route::post('/entrenos/{workout}/terminar', [WorkoutController::class, 'finish']);
        Route::delete('/entrenos/{workout}', [WorkoutController::class, 'destroy']);
        Route::get('/entrenos/{workout}/editar', [WorkoutEditController::class, 'edit']);
        Route::put('/entrenos/{workout}', [WorkoutEditController::class, 'update']);

        // Series una por una (JSON). La pantalla en vivo usa /sincronizar; estas quedan como API simple.
        Route::post('/entrenos/{workout}/series', [WorkoutController::class, 'addSet']);
        Route::patch('/series/{set}', [WorkoutController::class, 'updateSet']);
        Route::delete('/series/{set}', [WorkoutController::class, 'destroySet']);
        Route::post('/alertas/{alerta}/silenciar', [WorkoutController::class, 'silenciar']);

        Route::get('/ejercicios', [ExerciseController::class, 'index']);
        Route::get('/ejercicios/{exercise}', [ExerciseController::class, 'show']);
        Route::put('/ejercicios/{exercise}', [ExerciseController::class, 'update']);
        Route::post('/ejercicios/{exercise}/unir', [ExerciseController::class, 'unir']);
        Route::delete('/ejercicios/{exercise}', [ExerciseController::class, 'destroy']);
    });
    // Pantalla "Pronto" para módulos que aún no están listos (si queda alguno)
    if ($pendientes = array_keys(array_filter(Modulos::todos(), fn ($m) => ! $m['listo']))) {
        Route::get('/app/{modulo}', [AppController::class, 'modulo'])->whereIn('modulo', $pendientes)->name('modulo');
    }

    // API de tareas (la usa public/js/tasks.js): cada usuario ve solo las suyas
    Route::prefix('api')->group(function () {
        // Todo lo de la cuenta de una vez, para usar la app sin internet (public/js/sin-red.js)
        Route::get('/copia', CopiaController::class)->middleware('throttle:60,1');
        Route::get('/deporte', [DeporteController::class, 'datos']);
        Route::post('/deporte/sesiones', [DeporteController::class, 'store'])->middleware('throttle:60,1');
        Route::patch('/deporte/sesiones/{sesion}', [DeporteController::class, 'update']);
        Route::delete('/deporte/sesiones/{sesion}', [DeporteController::class, 'destroy']);
        Route::post('/deporte/deportes', [DeporteController::class, 'crearDeporte']);
        Route::delete('/deporte/deportes/{deporte}', [DeporteController::class, 'borrarDeporte']);
        Route::post('/deporte/metas', [DeporteController::class, 'crearMeta']);
        Route::delete('/deporte/metas/{meta}', [DeporteController::class, 'borrarMeta']);

        // Alimentación
        Route::get('/alimentacion', [AlimentacionController::class, 'datos']);
        Route::post('/alimentacion/entradas', [AlimentacionController::class, 'store'])->middleware('throttle:120,1');
        Route::patch('/alimentacion/entradas/{entrada}', [AlimentacionController::class, 'update']);
        Route::delete('/alimentacion/entradas/{entrada}', [AlimentacionController::class, 'destroy']);
        Route::post('/alimentacion/repetir', [AlimentacionController::class, 'repetir'])->middleware('throttle:30,1');
        Route::post('/alimentacion/guardadas', [AlimentacionController::class, 'guardar']);
        Route::post('/alimentacion/guardadas/{guardada}/usar', [AlimentacionController::class, 'usarGuardada'])->middleware('throttle:30,1');
        Route::delete('/alimentacion/guardadas/{guardada}', [AlimentacionController::class, 'borrarGuardada']);
        Route::post('/alimentacion/alimentos', [AlimentacionController::class, 'crearAlimento']);
        Route::delete('/alimentacion/alimentos/{alimento}', [AlimentacionController::class, 'borrarAlimento']);
        Route::post('/alimentacion/favoritos', [AlimentacionController::class, 'favorito']);
        Route::put('/alimentacion/agua', [AlimentacionController::class, 'agua']);
        Route::patch('/alimentacion/ajustes', [AlimentacionController::class, 'ajustes']);

        // Dinero
        Route::get('/dinero', [DineroController::class, 'datos']);
        Route::post('/dinero/movimientos', [DineroController::class, 'store'])->middleware('throttle:120,1');
        Route::patch('/dinero/movimientos/{movimiento}', [DineroController::class, 'update']);
        Route::delete('/dinero/movimientos/{movimiento}', [DineroController::class, 'destroy']);
        Route::post('/dinero/cuentas', [DineroController::class, 'crearCuenta']);
        Route::patch('/dinero/cuentas/{cuenta}', [DineroController::class, 'editarCuenta']);
        Route::delete('/dinero/cuentas/{cuenta}', [DineroController::class, 'borrarCuenta']);
        Route::post('/dinero/categorias', [DineroController::class, 'crearCategoria']);
        Route::patch('/dinero/categorias/{categoria}', [DineroController::class, 'editarCategoria']);
        Route::delete('/dinero/categorias/{categoria}', [DineroController::class, 'borrarCategoria']);
        Route::post('/dinero/fijos', [DineroController::class, 'crearFijo']);
        Route::patch('/dinero/fijos/{fijo}', [DineroController::class, 'editarFijo']);
        Route::delete('/dinero/fijos/{fijo}', [DineroController::class, 'borrarFijo']);
        Route::post('/dinero/fijos/{fijo}/pagar', [DineroController::class, 'pagarFijo'])->middleware('throttle:60,1');
        Route::post('/dinero/metas', [DineroController::class, 'crearMeta']);
        Route::patch('/dinero/metas/{meta}', [DineroController::class, 'editarMeta']);
        Route::delete('/dinero/metas/{meta}', [DineroController::class, 'borrarMeta']);
        Route::post('/dinero/metas/{meta}/aportar', [DineroController::class, 'aportar'])->middleware('throttle:60,1');
        Route::post('/dinero/deudas', [DineroController::class, 'crearDeuda']);
        Route::delete('/dinero/deudas/{deuda}', [DineroController::class, 'borrarDeuda']);
        Route::post('/dinero/deudas/{deuda}/abonar', [DineroController::class, 'abonar'])->middleware('throttle:60,1');
        Route::patch('/dinero/ajustes', [DineroController::class, 'ajustes']);

        // Música
        Route::post('/tutoriales/{modulo}', [PerfilController::class, 'tutorialVisto'])->whereIn('modulo', Tutoriales::modulos())->middleware('throttle:60,1');
        Route::patch('/perfil', [PerfilController::class, 'update'])->middleware('throttle:60,1');
        Route::get('/perfil/usuario-libre', [PerfilController::class, 'usuarioLibre'])->middleware('throttle:90,1');
        Route::post('/perfil/foto', [PerfilController::class, 'subirFoto'])->middleware('throttle:20,1');
        Route::delete('/perfil/foto', [PerfilController::class, 'quitarFoto']);
        Route::post('/perfil/portada', [PerfilController::class, 'subirPortada'])->middleware('throttle:20,1');
        Route::delete('/perfil/portada', [PerfilController::class, 'quitarPortada']);
        Route::put('/perfil/correo', [PerfilController::class, 'correo'])->middleware('throttle:6,1');
        Route::put('/perfil/contrasena', [PerfilController::class, 'contrasena'])->middleware('throttle:6,1');
        Route::put('/perfil/zona', [PerfilController::class, 'zona'])->middleware('throttle:30,1');
        Route::delete('/perfil/sesiones/{llave}', [PerfilController::class, 'cerrarSesion']);
        Route::delete('/perfil/sesiones', [PerfilController::class, 'cerrarOtras']);
        Route::delete('/perfil', [PerfilController::class, 'borrar'])->middleware('throttle:5,1');
        Route::get('/musica', [MusicaController::class, 'datos']);
        Route::post('/musica/subir', [MusicaController::class, 'iniciar'])->middleware('throttle:60,1');
        Route::post('/musica/subir/{subida}/parte', [MusicaController::class, 'parte'])->middleware('throttle:900,1');
        Route::post('/musica/subir/{subida}/terminar', [MusicaController::class, 'terminar'])->middleware('throttle:60,1');
        Route::delete('/musica/subir/{subida}', [MusicaController::class, 'cancelar']);
        Route::get('/musica/canciones/{cancion}/audio', [MusicaController::class, 'audio']);
        Route::get('/musica/canciones/{cancion}/portada', [MusicaController::class, 'portada']);
        Route::patch('/musica/canciones/{cancion}', [MusicaController::class, 'editarCancion']);
        Route::delete('/musica/canciones/{cancion}', [MusicaController::class, 'borrarCancion']);
        Route::post('/musica/canciones/{cancion}/escuchada', [MusicaController::class, 'escuchada'])->middleware('throttle:120,1');
        Route::post('/musica/listas', [MusicaController::class, 'crearLista']);
        Route::patch('/musica/listas/{lista}', [MusicaController::class, 'editarLista']);
        Route::delete('/musica/listas/{lista}', [MusicaController::class, 'borrarLista']);
        Route::put('/musica/listas/{lista}/canciones', [MusicaController::class, 'cancionesLista']);
        Route::post('/musica/enlaces', [MusicaController::class, 'crearEnlace'])->middleware('throttle:30,1');
        Route::delete('/musica/enlaces/{enlace}', [MusicaController::class, 'borrarEnlace']);
        Route::post('/musica/enfoque', [MusicaController::class, 'enfoque'])->middleware('throttle:30,1');
        Route::patch('/musica/ajustes', [MusicaController::class, 'ajustes']);
        Route::get('/calendario', [CalendarioController::class, 'datos']);
        Route::get('/calendario/alarmas', [CalendarioController::class, 'alarmas']);
        Route::post('/eventos', [CalendarioController::class, 'store'])->middleware('throttle:60,1');
        Route::patch('/eventos/{evento}', [CalendarioController::class, 'update']);
        Route::delete('/eventos/{evento}', [CalendarioController::class, 'destroy']);
        Route::get('/tasks', [TaskController::class, 'index']);
        Route::post('/tasks', [TaskController::class, 'store']);
        Route::patch('/tasks/{task}', [TaskController::class, 'update']);
        Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
        Route::post('/tasks/{task}/posponer', [TaskController::class, 'posponer']);
        Route::post('/tasks/{task}/imagenes', [TaskImagenController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('/tasks/{task}/imagenes/{nombre}', [TaskImagenController::class, 'destroy']);
        Route::get('/listas', [TaskListController::class, 'index']);
        Route::post('/listas', [TaskListController::class, 'store']);
        Route::patch('/listas/{lista}', [TaskListController::class, 'update']);
        Route::delete('/listas/{lista}', [TaskListController::class, 'destroy']);

        // Notificaciones en este dispositivo
        Route::post('/push', [PushController::class, 'suscribir']);
        Route::delete('/push', [PushController::class, 'desuscribir']);
        Route::post('/push/probar', [PushController::class, 'probar'])->middleware('throttle:6,1');

        // Sonido de los recordatorios
        Route::patch('/tono', [TonoController::class, 'ajustes']);
        Route::get('/tono/archivo', [TonoController::class, 'archivo']);
        Route::post('/tono/archivo', [TonoController::class, 'subir'])->middleware('throttle:10,1');
        Route::delete('/tono/archivo', [TonoController::class, 'quitar']);
    });
});
