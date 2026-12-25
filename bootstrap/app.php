<?php
/** Boots Laravel with this gateway's directory layout: routes, config, storage and language files live under app/. */

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(using: fn () => require app_path('routes.php'))
    ->withMiddleware(function (Middleware $middleware) {
        // Sessions start before routing: controller constructors and the "page not found" view use them.
        $middleware->use([
            PreventRequestsDuringMaintenance::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            RefreshOAuthToken::class,
            RedirectWhenAiravataIsDown::class,
        ]);
        $middleware->alias([
            'verifylogin' => VerifyLogin::class,
            'verifyauthorizeduser' => VerifyAuthorizedUser::class,
            'verifyadmin' => VerifyAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(fn (NotFoundHttpException|MethodNotAllowedHttpException $exception) => response()->view('error', [], 404));
    })
    ->create();

$app->useConfigPath($app->path('config'));
$app->useLangPath($app->path('lang'));
$app->useStoragePath($app->path('storage'));

return $app;
