# 🌙 Midnight Rise

**Después de la medianoche, viene tu amanecer.**

App todo en uno para convertirte en tu mejor versión en el tiempo que tú elijas: gym, planificación deportiva, alimentación, dinero, calendario, recordatorios y tu música, en un solo lugar.

Se instala en celular y PC como app (PWA), sin Play Store ni App Store.

> 🚧 En desarrollo: por ahora la app incluye la landing y un módulo de tareas.

## Tecnologías

- [Laravel](https://laravel.com) (PHP 8.3+) con SQLite
- PWA: `manifest.json` + service worker (`public/sw.js`)
- HTML, CSS y JavaScript sin frameworks en el frontend

## Correr en local

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Abre http://localhost:8000. La app (`/app`) solo funciona instalada: usa el botón **Instalar** desde Chrome o Edge.
