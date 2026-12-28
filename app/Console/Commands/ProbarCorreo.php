<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Manda un correo de prueba con lo que haya en el .env, para saber si el SMTP quedó bien. */
class ProbarCorreo extends Command
{
    protected $signature = 'correo:probar {correo : A dónde mandarlo}';

    protected $description = 'Envía un correo de prueba';

    public function handle(): int
    {
        if (! \App\Support\Correo::listo()) {
            $this->error('Falta MAIL_MAILER=smtp en el .env (o correr php artisan config:clear).');

            return self::FAILURE;
        }
        try {
            Mail::raw('Si lees esto, '.config('app.name').' ya puede enviar correos.', fn ($m) => $m->to($this->argument('correo'))->subject('Prueba de correo'));
        } catch (Throwable $e) {
            $this->error('No salió: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Enviado. Revisa la bandeja de entrada y también el spam.');

        return self::SUCCESS;
    }
}
