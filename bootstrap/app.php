<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepChildrenInside;
use App\Http\Middleware\KeepMessagesForPages;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackUserActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

use App\Http\Middleware\CheckAuthority;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        channels: __DIR__ . '/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(SecurityHeaders::class);
        $middleware->encryptCookies(except: ['appearance', 'locale', 'sidebar_state']);

        // Spaces at the start and end count in tests, code and answers
        $middleware->trimStrings(except: [
            fn ($request) => $request->is('staff/problems', 'staff/problems/*', 'problems/*/submissions/create'),
        ]);

        $middleware->web(append: [
            KeepMessagesForPages::class,
            KeepChildrenInside::class,
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            TrackUserActivity::class,
        ]);

        // Before the pages that need a user send the child to the login page
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, KeepChildrenInside::class);

        $middleware->alias([
            'throttle' => \App\Http\Middleware\ThrottleEachRoute::class,
            'can_authority' => \App\Http\Middleware\CheckAuthority::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
