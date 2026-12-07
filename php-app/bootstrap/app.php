<?php

use App\Services\Procurement\BusinessRuleViolation;
use App\Services\Procurement\BusinessToolsUnavailable;
use Illuminate\Auth\Access\AuthorizationException;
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
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (BusinessRuleViolation $exception, Request $request) {
            if (str_starts_with($request->path(), 'internal/procurement')) {
                return response()->json(['error' => $exception->errorCode, 'message' => $exception->getMessage()], $exception->status);
            }
        });
        $exceptions->render(function (BusinessToolsUnavailable $exception, Request $request) {
            if (str_starts_with($request->path(), 'internal/procurement')) {
                return response()->json(['error' => 'business_tools_unavailable'], 503);
            }
        });
        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (str_starts_with($request->path(), 'internal/procurement')) {
                return response()->json(['error' => 'forbidden'], 403);
            }
        });
    })->create();
