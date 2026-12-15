<?php

use App\Exceptions\GatewayValidationException;
use App\Exceptions\PaymentUnavailableException;
use App\Http\Middleware\EnsureServiceToken;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsNotBlocked;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'not-blocked' => EnsureUserIsNotBlocked::class,
            'service.token' => EnsureServiceToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => __('Unauthenticated.'),
                'errors' => (object) [],
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $message = $exception->getMessage();

            return response()->json([
                'message' => $message !== '' ? $message : __('Forbidden'),
                'errors' => (object) [],
            ], 403);
        });

        $exceptions->render(function (PaymentUnavailableException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => $exception->errorCode,
                ...($exception->transaction === null ? [] : ['transaction_id' => $exception->transaction->id]),
                'errors' => (object) [],
            ], 503);
        });

        $exceptions->render(function (GatewayValidationException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => 'gateway_rejected',
                'errors' => $exception->errors,
            ], 422);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $exception->getStatusCode();

            if (! in_array($status, [401, 403, 404, 405, 419, 429, 500, 503], true)) {
                return null;
            }

            $defaults = [
                401 => __('Unauthenticated.'),
                403 => __('Forbidden'),
                404 => __('Not Found'),
                405 => 'Método não permitido.',
                419 => 'A página expirou.',
                429 => __('Too Many Attempts.'),
                500 => __('Server Error'),
                503 => __('Service Unavailable'),
            ];

            $message = $exception->getMessage();
            if ($message !== '') {
                $translated = __($message);
                $message = is_string($translated) ? $translated : $message;
            } else {
                $message = $defaults[$status] ?? __('Server Error');
            }

            return response()->json([
                'message' => $message,
                'errors' => (object) [],
            ], $status, $exception->getHeaders());
        });
    })->create();
