<?php

use App\Domain\Tenancy\Http\SetCurrentOrganization;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['organization' => SetCurrentOrganization::class]);
        // The Android app is not a browser form: it proves itself with the duty's code instead.
        $middleware->validateCsrfTokens(except: ['api/phone/positions']);
        // Resolve the organisation before route model binding loads tenant models.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetCurrentOrganization::class);
        $middleware->prependToPriorityList(before: SetCurrentOrganization::class, prepend: EnsureEmailIsVerified::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
