<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn ($request, $error) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function ($response, $error, $request) {
            if (!$request->is('api/*') || $response->getStatusCode() < 400) return $response;
            $status = $response->getStatusCode();
            $body = json_decode($response->getContent(), true) ?: [];
            $defaults = [401 => 'Inicia sesión para continuar.', 403 => 'No tienes permiso para realizar esta operación.',
                404 => 'El registro o la ruta no existe.', 405 => 'Esta operación no está disponible.',
                422 => 'Revisa los datos enviados.', 429 => 'Demasiadas solicitudes. Espera un momento e intenta nuevamente.'];
            $message = $status >= 500 ? 'No se pudo completar la operación. Intenta nuevamente o contacta al administrador.'
                : ($body['message'] ?? $defaults[$status] ?? 'No se pudo completar la solicitud.');
            if ($status === 429) $message = $defaults[429];
            $response->setContent(json_encode(['message' => $message, 'errors' => (object) ($body['errors'] ?? [])], JSON_UNESCAPED_UNICODE));
            $response->headers->set('Content-Type', 'application/json');
            return $response;
        });
    })->create();
