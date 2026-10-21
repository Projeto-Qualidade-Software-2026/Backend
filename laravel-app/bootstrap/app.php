<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Atrás do Caddy: confia nos cabeçalhos X-Forwarded-* para pegar o IP real
        // do usuário (usado na auditoria) e o esquema https. A API não é exposta
        // diretamente: só o Caddy alcança o container.
        $middleware->trustProxies(at: '*');

        // APIs não devem redirecionar para uma página de login.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/login'
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Retorna erros da API em JSON, inclusive falhas de autenticação.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $exception) =>
                $request->is('api/*') || $request->expectsJson()
        );
    })
    ->create();
?>
