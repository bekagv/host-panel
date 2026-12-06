<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Configuration\Exceptions;
return Application::configure(basePath: dirname(__DIR__))->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')->withCommands([__DIR__.'/../app/Console/Commands'])->withMiddleware(function (Middleware $middleware) {$middleware->validateCsrfTokens(except: ['api/v1/agent/enroll','api/v1/agent/heartbeat']);})->withExceptions(function (Exceptions $exceptions) {})->create();
