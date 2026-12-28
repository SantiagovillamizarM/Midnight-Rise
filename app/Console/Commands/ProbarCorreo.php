<?php

namespace App\Console\Commands;

use App\Mail\CodigoCorreo;
use App\Support\Correo;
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
        if (! Correo::listo()) {
            $this->error('Falta MAIL_MAILER=smtp en el .env (o correr php artisan config:clear).');

            return self::FAILURE;
        }
        try {
            // El mismo diseño que reciben los usuarios, con un código que no abre nada
            Mail::to($this->argument('correo'))->send(new CodigoCorreo('000000', Correo::CONFIRMAR, 'Nox'));
        } catch (Throwable $e) {
            $this->error('No salió: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Enviado. Revisa la bandeja de entrada y también el spam.');

        return self::SUCCESS;
    }
}
