<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sin sesión → pantalla de entrar. Con sesión e intentando entrar/registrarse → la app.
        $middleware->redirectGuestsTo('/app/entrar');
        $middleware->redirectUsersTo('/app');

        // Zona horaria del dispositivo: la escribe el navegador (JS), así que no va cifrada
        $middleware->encryptCookies(except: ['tz']);

        // Botones de la notificación: los manda el service worker sin token, con URL firmada
        $middleware->validateCsrfTokens(except: ['avisos/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Formulario abierto demasiado tiempo (token vencido): en vez de la página
        // "419 Page Expired", volver al formulario con un aviso y lo que se escribió.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            return redirect()->back()
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => 'La página estuvo abierta mucho tiempo. Inténtalo de nuevo.']);
        });
    })->create();
