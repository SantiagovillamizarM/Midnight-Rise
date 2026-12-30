<p align="center">
  <img src="docs/img/portada.jpg" alt="Midnight Rise en computador y en celular: el inicio con un paisaje al atardecer y la agenda del día" width="100%">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/PHP-8.3-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3">
  <img src="https://img.shields.io/badge/SQLite-0F80CC?style=for-the-badge&logo=sqlite&logoColor=white" alt="SQLite">
  <img src="https://img.shields.io/badge/JavaScript-sin_frameworks-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black" alt="JavaScript sin frameworks">
  <img src="https://img.shields.io/badge/PWA-instalable-5A0FC8?style=for-the-badge&logo=pwa&logoColor=white" alt="PWA instalable">
  <img src="https://img.shields.io/badge/pruebas-320-7FE0A8?style=for-the-badge" alt="320 pruebas">
</p>

<h3 align="center">Gym, deporte, comida, dinero, calendario, recordatorios y música en una sola app.</h3>

<p align="center">
  <a href="#-un-vistazo">Un vistazo</a> ·
  <a href="#-módulos">Módulos</a> ·
  <a href="#-por-dentro">Por dentro</a> ·
  <a href="#-correrla-en-tu-computador">Correrla</a>
</p>

---

**Midnight Rise** reúne en un solo lugar lo que normalmente está repartido en seis aplicaciones. Los módulos se hablan entre sí: el entreno de hoy aparece en el calendario, lo que corres suma a las calorías del día y el inicio te dice qué sigue.

Se descarga para Windows, Android y Linux, y se instala desde el navegador en iPhone y Mac. Sin tiendas de aplicaciones.

## 🌙 Un vistazo

<table>
  <tr>
    <td width="50%"><img src="docs/img/dia.jpg" alt="Calendario mensual y lista de recordatorios"></td>
    <td width="50%"><img src="docs/img/gym.jpg" alt="Rutina de hoy en el gym y actividad de las últimas semanas"></td>
  </tr>
  <tr>
    <td><img src="docs/img/cuerpo.jpg" alt="Resumen semanal de deporte, calorías del día y mejores marcas"></td>
    <td><img src="docs/img/dinero.jpg" alt="Saldo, gastos por categoría y presupuestos"></td>
  </tr>
  <tr>
    <td><img src="docs/img/musica.jpg" alt="Reproductor de música, listas y bloques de enfoque"></td>
    <td><img src="docs/img/nox.jpg" alt="Nox, la mascota, explicando un módulo"></td>
  </tr>
</table>

<sub>Las capturas usan una cuenta de demostración con datos inventados.</sub>

## ✨ Módulos

| | Módulo | Qué hace |
|:-:|---|---|
| 🏠 | **Inicio** | La agenda de hoy y el estado de cada módulo, con un paisaje que cambia según la hora. |
| ✅ | **Recordatorios** | Fechas, repeticiones, grupos, imágenes y alarma con tono propio. |
| 📅 | **Calendario** | Eventos, recordatorios, entrenos, partidos y pagos en una misma vista. |
| 🏋️ | **Gym** | Rutinas, series en vivo, descansos, superseries, récords, racha y consejos según lo que levantas. |
| 🏃 | **Deporte** | Sesiones, partidos, metas semanales y mejores marcas en 11 deportes, más los que agregues. |
| 🥗 | **Alimentación** | Calorías, macros y agua, con 129 alimentos incluidos, varios de ellos colombianos. |
| 💰 | **Dinero** | Cuentas, presupuestos, pagos fijos, metas de ahorro y deudas, en 52 monedas. Recomienda estrategias de ahorro según tus números. |
| 🎧 | **Música** | Tus canciones, enlaces de Spotify, listas y temporizador de enfoque. |

Y **Nox**, la mascota: anda por la app, reacciona, te enseña cada módulo la primera vez que entras y te recomienda qué hacer según tus datos y el módulo donde estés.

## 🔧 Por dentro

```mermaid
flowchart LR
    C["📱 Celular<br/>PWA"] --> A
    P["💻 PC<br/>PWA"] --> A
    W["🪟 Windows<br/>C# + WebView2"] --> A
    M["🤖 Android<br/>Trusted Web Activity"] --> A
    X["🐧 Linux<br/>Electron"] --> A
    A["Laravel 13<br/>pantallas y API"] --> L["app/Support<br/>lógica de cada módulo"]
    L --> D[("SQLite")]
    A --> F["Archivos privados<br/>música e imágenes"]
    T["Tareas cada minuto"] --> L
    T -- "avisos push" --> C
    T -- "avisos push" --> P
```

Algunos problemas que resuelve:

- **La música no se corta al cambiar de pantalla.** Cada pantalla es una página completa, así que el navegador destruiría el reproductor. Mientras algo suena, [`navegar.js`](public/js/navegar.js) cambia solo el contenido y limpia lo que dejó la pantalla anterior.
- **Toda la app funciona sin internet.** Abres cualquier pantalla, creas, editas y borras; lo que hagas queda en el dispositivo y [`sin-red.js`](public/js/sin-red.js) lo sube una sola vez cuando vuelve la conexión. Las canciones descargadas también suenan. Solo necesita internet lo que viene de afuera, como Spotify.
- **El gym funciona sin señal.** Las series se guardan en el celular y [`gym-sync.js`](public/js/gym-sync.js) las sube cuando vuelve la conexión.
- **Cada quien en su hora.** Avisos, rachas y «hoy» se calculan con la zona horaria de la persona, no la del servidor.
- **Cerrar sin apagar.** Una página web no puede quedarse junto al reloj, así que hay un [programa de Windows](escritorio/MidnightRise.cs) de un solo archivo (1 MB) donde la música y las alarmas siguen.
- **Códigos en vez de enlaces.** Los correos traen un código de 6 dígitos, porque un enlace abriría el navegador y no la app instalada.

<details>
<summary><b>Cómo está organizado</b></summary>

```
app/Http/Controllers   Rutas de pantallas y API
app/Support            La lógica de cada módulo
app/Console/Commands   Avisos programados
resources/views        Pantallas (Blade)
public/js · public/css Interfaz, sin paso de compilación
escritorio             Programa de Windows
android                App de Android (.apk)
linux                  Programa de Linux (.deb)
tests/Feature          Pruebas
```

</details>

## 🚀 Correrla en tu computador

Necesitas PHP 8.3 o más nuevo y Composer.

```sh
git clone https://github.com/SantiagovillamizarM/Midnight-Rise.git
cd Midnight-Rise
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Abre `http://localhost:8000` en Chrome o Edge y usa el botón **Instalar**: la app solo se abre instalada.

| Para | Comando |
|---|---|
| Recibir los avisos programados | `php artisan schedule:work` |
| Correr las pruebas | `php vendor/bin/phpunit` |
| Compilar el programa de Windows | `powershell -File escritorio/construir.ps1` |
| Armar el `.apk` de Android | `powershell -File android/construir.ps1` |
| Armar el `.deb` de Linux | `node linux/construir.mjs` |
| Probar el envío de correos | `php artisan correo:probar tu@correo.com` |

El inicio de sesión con Google y los correos son opcionales: se activan al llenar `GOOGLE_*` y `MAIL_*` en el `.env`.

---

<p align="center">
  Hecho por <a href="https://github.com/SantiagovillamizarM"><b>Santiago Villamizar Mantilla</b></a><br>
  <sub>Después de la medianoche, viene tu amanecer.</sub>
</p>
