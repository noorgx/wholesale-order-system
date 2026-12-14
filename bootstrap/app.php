<?php

use App\Application\Ordering\ConcurrentUpdate;
use App\Application\Ordering\UnknownProducts;
use App\Domain\Inventory\InsufficientStock;
use App\Domain\Ordering\IllegalTransition;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequestId;
use App\Support\Problem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestId::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $api = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen($api);

        // Expected business outcomes are not errors worth a stack trace.
        $exceptions->dontReport([InsufficientStock::class, IllegalTransition::class, ConcurrentUpdate::class, UnknownProducts::class]);

        $exceptions->render(function (Throwable $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }

            // Laravel wraps some exceptions (403 for AuthorizationException); look at the original.
            if ($e instanceof HttpExceptionInterface && $e->getPrevious() !== null) {
                $e = $e->getPrevious();
            }

            return match (true) {
                $e instanceof InsufficientStock => Problem::make(409, 'Not enough stock', $e->getMessage(), 'insufficient-stock', ['shortages' => $e->shortages]),
                $e instanceof UnknownProducts => Problem::make(422, 'Unknown products', $e->getMessage(), 'unknown-products', ['skus' => $e->skus]),
                $e instanceof IllegalTransition => Problem::make(409, 'Status change not allowed', $e->getMessage(), 'illegal-transition', ['from' => $e->from->value, 'to' => $e->to->value]),
                $e instanceof ConcurrentUpdate => Problem::make(409, 'Changed by someone else', $e->getMessage(), 'concurrent-update'),
                $e instanceof ValidationException => Problem::make(422, 'Invalid request', $e->getMessage(), 'validation', ['errors' => $e->errors()]),
                $e instanceof InvalidArgumentException => Problem::make(422, 'Invalid request', $e->getMessage(), 'validation'),
                $e instanceof AuthenticationException => Problem::make(401, 'Not signed in', 'Send a valid bearer token.', 'unauthenticated'),
                $e instanceof MissingAbilityException => Problem::make(403, 'Token lacks permission', 'This token does not have the ability this endpoint needs.', 'missing-ability'),
                $e instanceof AuthorizationException => Problem::make(403, 'Forbidden', $e->getMessage() ?: null, 'forbidden'),
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => Problem::make(404, 'Not found', null, 'not-found'),
                $e instanceof ThrottleRequestsException => Problem::make(429, 'Too many requests', 'Slow down and retry after the Retry-After seconds.', 'rate-limited')->withHeaders($e->getHeaders()),
                $e instanceof HttpExceptionInterface => Problem::make($e->getStatusCode(), $e->getMessage() ?: 'HTTP error')->withHeaders($e->getHeaders()),
                default => config('app.debug') ? null : Problem::make(500, 'Server error', 'Something went wrong on our side. Quote the request_id when you contact us.', 'server-error'),
            };
        });
    })->create();
