<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureCredentialVersion;
use App\Http\Middleware\PrivateAccountResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['message', 'decline_note']);

        // Heroku terminates TLS at its router. Trust only the client IP/scheme/port headers it sets;
        // X-Forwarded-Host is passed through from clients there, so it must never be trusted.
        if ($trustedProxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(
                at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)),
                headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
            );
        }


        $middleware->alias(['account.active' => EnsureActiveAccount::class, 'credentials.current' => EnsureCredentialVersion::class, 'administrator' => EnsureAdministrator::class, 'account.private' => PrivateAccountResponse::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'token', 'invitation_token', 'invitation_url', 'activation_token', 'activation_url']);
        $exceptions->respond(function ($response) {
            if (request()->is('reset-password*', 'account*', 'admin*', 'login', 'register', 'forgot-password', 'mentor-invitations*', 'mentor-activations*', 'mentorship-requests*', 'mentors/*')) {
                $response->headers->set('Cache-Control', 'no-store, private');
                $response->headers->set('Referrer-Policy', 'no-referrer');
            }

            return $response;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
