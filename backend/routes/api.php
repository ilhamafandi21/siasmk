<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TenantContextController;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\EnsurePlatformRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'service' => 'siasmk-api',
            'version' => 'v1',
        ]);
    });

    Route::middleware(['auth:sanctum', EnsurePlatformRole::class.':platform_super_admin,platform_admin'])
        ->get('/platform/status', fn () => response()->json(['status' => 'ok', 'scope' => 'platform-admin']));

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/school/context', [TenantContextController::class, 'show'])
                ->middleware(ResolveTenant::class);
        });
    });
});
