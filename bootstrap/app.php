<?php
/** Boots Laravel with this gateway's directory layout: routes, config, storage and language files live under app/. */

use Airavata\API\Error\AuthorizationException;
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
            VerifyFormToken::class,
            RefreshOAuthToken::class,
            RedirectWhenAiravataIsDown::class,
        ]);
        $middleware->preventRequestForgery(except: ['api-login']); // for clients without a session
        $middleware->alias([
            'verifylogin' => VerifyLogin::class,
            'verifyauthorizeduser' => VerifyAuthorizedUser::class,
            'verifyadmin' => VerifyAdmin::class,
            'verifyeditadmin' => VerifyEditAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(fn (NotFoundHttpException|MethodNotAllowedHttpException $exception) => response()->view('error', [], 404));
        $exceptions->render(function (AuthorizationException $exception, $request) {
            $message = 'You do not have permission to do this.';
            return $request->ajax() ? response()->json(['error' => $message], 403) : response()->view('error', ['message' => $message], 403);
        });
        // A form left open until its session ended
        $exceptions->respond(fn ($response) => $response->getStatusCode() === 419 && !request()->ajax()
            ? back()->with('page-expired', true)
            : $response);
    })
    ->create();

$app->useConfigPath($app->path('config'));
$app->useLangPath($app->path('lang'));
$app->useStoragePath($app->path('storage'));

return $app;
