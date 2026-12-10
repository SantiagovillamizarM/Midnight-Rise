<?php

use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

// Landing: presenta la app y tiene el botón "Instalar"
Route::view('/', 'landing')->name('landing');

// La app (lo que se abre al tocar el ícono instalado)
Route::view('/app', 'app')->name('app');

// API de tareas (la usa public/js/tasks.js)
Route::prefix('api')->group(function () {
    Route::get('/tasks', [TaskController::class, 'index']);
    Route::post('/tasks', [TaskController::class, 'store']);
    Route::patch('/tasks/{task}', [TaskController::class, 'update']);
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
});
