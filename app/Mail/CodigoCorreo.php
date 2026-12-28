<?php

namespace App\Mail;

use App\Support\Correo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** El correo con el código de 6 dígitos (recuperar contraseña o confirmar correo). */
class CodigoCorreo extends Mailable
{
    public function __construct(public string $codigo, public string $tipo, public string $nombre) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->codigo} es tu código de ".config('app.name'));
    }

    public function content(): Content
    {
        $recuperar = $this->tipo === Correo::RECUPERAR;

        return new Content(view: 'correo.codigo', text: 'correo.codigo-texto', with: [
            'saludo' => 'Hola, '.Str::before(trim($this->nombre), ' '),
            'titulo' => $recuperar ? 'Crea una contraseña nueva' : 'Confirma que eres tú',
            // Recuperar es de noche y confirmar, un amanecer: portada y colores van juntos (ver resources/correo/dibujar.php)
            'portada' => resource_path('correo/portada-'.($recuperar ? 'recuperar' : 'confirmar').'.jpg'),
            'color' => $recuperar ? '#b7b1ff' : '#ffc09a',
            'degradado' => $recuperar ? 'linear-gradient(120deg,#8f9bff,#c3b4ff 55%,#efe6ff)' : 'linear-gradient(120deg,#ff9fb0,#ffc08f 55%,#ffe6b0)',
            'motivo' => $recuperar ? 'Usa este código en la app para crear una contraseña nueva:' : 'Usa este código en la app para confirmar tu correo:',
            'siNo' => $recuperar
                ? 'Si no lo pediste, ignora este correo: tu contraseña sigue igual.'
                : 'Si no creaste una cuenta con este correo, puedes ignorarlo.',
            'minutos' => Correo::MINUTOS,
        ]);
    }
}
