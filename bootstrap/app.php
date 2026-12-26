<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/webhooks.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Só o endereço de APP_URL e os subdomínios dele: com outro, o link de senha sairia no e-mail apontando para lá.
        $middleware->trustHosts();
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(fn (AuthenticationException $exception, Request $request): ?JsonResponse => $request->is('api/*')
            ? response()->json(['message' => 'Entre na sua conta de novo.'], 401)
            : null);

        // No 404, a mensagem padrão muda entre "não existe" e "não é seu", e contaria que o número existe.
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request): ?JsonResponse {
            $message = match ($exception->getStatusCode()) {
                404 => 'Não encontrado.',
                429 => 'Muitas tentativas. Espere um minuto e tente de novo.',
                default => null,
            };

            return is_null($message) || ! $request->is('api/*')
                ? null
                : response()->json(['message' => $message], $exception->getStatusCode(), $exception->getHeaders());
        });
    })
    ->create();
