<?php

use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTokenCanAct;
use App\Http\Middleware\ImpersonationGuard;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCurrentTeam;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'team' => SetCurrentTeam::class,
            'token.ability' => EnsureTokenCanAct::class,
            'platform.admin' => EnsurePlatformAdmin::class,
        ]);

        // Security headers (CSP, clickjacking, MIME sniffing...) on every response.
        $middleware->append(SecurityHeaders::class);

        // Time limit and blocked actions while an admin is "logged in as" someone.
        $middleware->web(append: [ImpersonationGuard::class]);

        // The team must be known before route model binding looks up
        // {product} or {category}; otherwise the lookup isn't team-scoped and
        // another team's record could be loaded. Auth still runs first.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetCurrentTeam::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Hide internal model class names from API consumers on a 404.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Resource not found.'], 404);
            }
        });
    })->create();
