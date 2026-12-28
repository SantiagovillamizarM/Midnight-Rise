<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Notificaciones push (Web Push con claves VAPID). Las claves salen de VAPID_PUBLIC_KEY /
 * VAPID_PRIVATE_KEY si están en .env; si no, se crean solas la primera vez y se guardan en
 * storage/app/private/vapid.json (fuera de git). Si se cambian, los dispositivos tienen que
 * volver a activar los avisos.
 */
class Push
{
    private static ?array $claves = null;

    /** En las pruebas: en vez de enviar, se guarda aquí [user_id, aviso]. */
    public static ?array $fingidos = null;

    public static function fingir(): void
    {
        self::$fingidos = [];
    }

    /** @return array{publicKey: string, privateKey: string} */
    public static function claves(): array
    {
        if (self::$claves) {
            return self::$claves;
        }
        if (config('services.webpush.public') && config('services.webpush.private')) {
            return self::$claves = ['publicKey' => config('services.webpush.public'), 'privateKey' => config('services.webpush.private')];
        }

        $archivo = storage_path('app/private/vapid.json');
        if (File::exists($archivo) && ($c = json_decode(File::get($archivo), true)) && isset($c['publicKey'], $c['privateKey'])) {
            return self::$claves = $c;
        }

        $c = self::crear();
        File::ensureDirectoryExists(dirname($archivo));
        File::put($archivo, json_encode($c));
        @chmod($archivo, 0600);

        return self::$claves = $c;
    }

    public static function clavePublica(): string
    {
        return self::claves()['publicKey'];
    }

    /**
     * Crea el par de claves VAPID (curva P-256). Usa el archivo de OpenSSL del proyecto: el del sistema
     * no se encuentra en Windows, y en Plesk mirar fuera del sitio da error (open_basedir).
     */
    private static function crear(): array
    {
        $opciones = [
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'private_key_bits' => 2048, // no cuenta para esta curva, pero PHP da error si falta
            'config' => resource_path('openssl.cnf'),
        ];
        $clave = openssl_pkey_new($opciones);
        $ec = $clave ? openssl_pkey_get_details($clave)['ec'] ?? null : null;
        if (! $ec) {
            return VAPID::createVapidKeys();
        }
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        $pad = fn (string $bin) => str_pad($bin, 32, "\0", STR_PAD_LEFT);

        return [
            'publicKey' => $b64("\x04".$pad($ec['x']).$pad($ec['y'])),
            'privateKey' => $b64($pad($ec['d'])),
        ];
    }

    /**
     * Manda una notificación a todos los dispositivos del usuario. Borra las suscripciones
     * que ya no sirven (desinstaló la app o quitó el permiso). Devuelve a cuántos llegó.
     *
     * @param  array{title: string, body?: string, tag?: string, url?: string, actions?: array, data?: array}  $aviso
     */
    public static function enviar(User $user, array $aviso): int
    {
        $subs = $user->pushSubscriptions()->get();
        if ($subs->isEmpty()) {
            return 0;
        }
        if (self::$fingidos !== null) {
            self::$fingidos[] = [$user->id, $aviso];

            return $subs->count();
        }

        // Los servicios de push (Apple sobre todo) solo aceptan https: o mailto: como contacto
        $url = rtrim((string) config('app.url'), '/');
        $contacto = str_starts_with($url, 'https://') ? $url : 'mailto:avisos@midnightrise.app';
        $push = new WebPush(['VAPID' => ['subject' => $contacto] + self::claves()], ['TTL' => 3600, 'urgency' => 'high']);
        $json = json_encode($aviso, JSON_UNESCAPED_UNICODE);
        foreach ($subs as $s) {
            $push->queueNotification(Subscription::create([
                'endpoint' => $s->endpoint,
                'keys' => ['p256dh' => $s->p256dh, 'auth' => $s->auth],
            ]), $json);
        }

        $ok = 0;
        foreach ($push->flush() as $r) {
            if ($r->isSuccess()) {
                $ok++;
            } elseif ($r->isSubscriptionExpired()) {
                $user->pushSubscriptions()->where('endpoint', $r->getEndpoint())->delete();
            } else {
                Log::warning('Push no enviado', ['motivo' => $r->getReason()]);
            }
        }

        return $ok;
    }
}
