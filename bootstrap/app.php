<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLanguage;
use App\Support\Languages;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', Languages::COOKIE]);

        // In produzione si risponde solo all'indirizzo di APP_URL: i link delle email nascono da lì.
        $middleware->trustHosts(at: fn () => ['^'.preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST)).'$'], subdomains: false);

        // La pagina iniziale dipende dal ruolo: la sceglie la rotta "home".
        $middleware->redirectUsersTo('/');

        // Prima solo con il cookie, per tutte le risposte, anche gli errori; poi appena si sa chi è.
        $middleware->append(SetLanguage::class);
        $middleware->appendToPriorityList(StartSession::class, SetLanguage::class);

        $middleware->web(append: [
            SetLanguage::class,
            EnsureUserIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() !== 403 || $request->expectsJson() || $request->user() === null) {
                return $response;
            }

            return Inertia::render('forbidden')->toResponse($request)->setStatusCode(403);
        });
    })->create();
