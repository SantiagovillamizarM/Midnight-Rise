<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Avisos de los recordatorios. En el servidor: cron cada minuto con `php artisan schedule:run`
Schedule::command('recordatorios:avisar')->everyMinute()->withoutOverlapping(5);
// Grupo "Gym": "prepárate para entrenar" antes de la hora de cada rutina
Schedule::command('gym:avisar')->everyMinute()->withoutOverlapping(5);
// Eventos del calendario con aviso
Schedule::command('calendario:avisar')->everyMinute()->withoutOverlapping(5);
// Partidos y sesiones de deporte agendados con aviso
Schedule::command('deporte:avisar')->everyMinute()->withoutOverlapping(5);
Schedule::command('agua:avisar')->everyMinute()->withoutOverlapping(5);
Schedule::command('dinero:avisar')->everyMinute()->withoutOverlapping(5);
// Los recordatorios de una sola vez, ya hechos, se borran a los 30 días
Schedule::command('recordatorios:limpiar')->dailyAt('03:30');
// Registro de lo que se subió desde la app sin internet
Schedule::command('cambios:limpiar')->dailyAt('03:40');
