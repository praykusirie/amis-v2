<?php

use App\Http\Middleware\EnsurePortalOnlyUser;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTwoFactorForAdmins;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(prepend: [SecurityHeaders::class]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureUserIsActive::class,
            EnsurePortalOnlyUser::class,
            RequireTwoFactorForAdmins::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            // Runs before the session starts, so the flag travels in the URL. The homework and exam forms use it.
            if ($request->isMethod('POST') && preg_match('#^homework(?:/([0-9a-f-]{36}))?$#', $request->path(), $m)) {
                return redirect(isset($m[1]) ? "/homework/{$m[1]}/edit?too_large=1" : '/homework/create?too_large=1');
            }
            if ($request->isMethod('POST') && $request->path() === 'exams/worksheets') {
                return redirect('/exams/worksheets/create?too_large=1');
            }
            if ($request->isMethod('POST') && preg_match('#^exams(?:/([0-9a-f-]{36})/resubmit)?$#', $request->path(), $m)) {
                return redirect(isset($m[1]) ? "/exams/{$m[1]}/resubmit?too_large=1" : '/exams/create?too_large=1');
            }

            return null;
        });
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($status === 419 && ! $request->expectsJson()) {
                if (auth()->check()) {
                    return redirect()->back()->with('message', 'Your session has expired. Please try again.');
                }

                return redirect()->route('login')->with('message', 'Your session has expired. Please try again.');
            }

            $showErrorPage = in_array($status, [403, 404])
                || ($status === 500 && ! app()->hasDebugModeEnabled());

            if ($showErrorPage && ! $request->expectsJson()) {
                return Inertia::render('error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();
