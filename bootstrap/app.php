<?php

use App\Http\Middleware\AdminOnly;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(commands: __DIR__.'/../routes/console.php', api: __DIR__.'/../routes/api.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['admin' => AdminOnly::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = match (true) {
                $e instanceof ValidationException => 422,
                $e instanceof AuthenticationException => 401,
                $e instanceof AuthorizationException => 403,
                $e instanceof ModelNotFoundException => 404,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };
            $message = match ($status) {
                401 => 'Authentication required or credentials invalid.',
                403 => 'This action is not permitted.',
                404 => 'Resource not found.',
                405 => 'Method not allowed.',
                409 => $e->getMessage(),
                422 => 'Please check the highlighted fields.',
                429 => 'Too many requests. Please try again later.',
                default => 'Unable to complete this request.',
            };

            return response()->json([
                'data' => null, 'message' => $message,
                'errors' => $e instanceof ValidationException ? $e->errors() : (object) [],
            ], $status, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
        });
    })->create();
