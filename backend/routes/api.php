<?php

use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\HealthCheckController;
use App\Http\Controllers\Api\PetController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RedactRoleSensitiveFields;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| PETSYSTEM V3 API REST initial routes configuration.
|
*/

// Liveness: confirma que a aplicação Laravel está respondendo.
Route::get('/health/live', [HealthCheckController::class, 'live']);

// Readiness: confirma que a aplicação está pronta para operar com o banco.
Route::get('/health/ready', [HealthCheckController::class, 'ready']);

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, RedactRoleSensitiveFields::class])->group(function () {
    Route::middleware('can:users.manage')->group(function () {
        Route::get('/users', [\App\Http\Controllers\Api\TeamController::class, 'index']);
        Route::post('/users', [\App\Http\Controllers\Api\TeamController::class, 'store']);
        Route::patch('/users/{user}', [\App\Http\Controllers\Api\TeamController::class, 'update']);
    });
    Route::get('/dashboard/overview', [DashboardController::class, 'overview']);
    Route::get('/dashboard/metrics', [DashboardController::class, 'metrics'])->middleware('can:dashboard.finance.view');
    Route::post('/attendances/{attendance}/claim', [AttendanceController::class, 'claim']);
    Route::get('/veterinarians', fn () => \App\Models\User::where('active', true)
        ->where('role', \App\Models\User::ROLE_VETERINARIAN)->orderBy('name')->get(['id', 'name']));
    foreach ([
        'clients' => ClientController::class,
        'pets' => PetController::class,
        'services' => ServiceController::class,
        'appointments' => AppointmentController::class,
        'attendances' => AttendanceController::class,
    ] as $resource => $controller) {
        Route::apiResource($resource, $controller)
            ->middlewareFor(['index', 'show'], 'can:'.$resource.'.view')
            ->middlewareFor('store', 'can:'.$resource.'.create')
            ->middlewareFor('update', 'can:'.$resource.'.update')
            ->middlewareFor('destroy', 'can:'.$resource.'.delete');
    }
});
