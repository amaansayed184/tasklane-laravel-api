<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OverdueController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

if (config('overdue.token')) {
    Route::post('jobs/overdue', OverdueController::class);
}

Route::middleware('throttle:12,1')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('projects', [ProjectController::class, 'index']);
    Route::get('projects/{id}', [ProjectController::class, 'show'])->whereNumber('id');
    Route::get('tasks', [TaskController::class, 'index']);
    Route::get('tasks/{id}', [TaskController::class, 'show'])->whereNumber('id');
    Route::patch('tasks/{id}/status', [TaskController::class, 'status'])->whereNumber('id');

    Route::middleware('admin')->group(function () {
        Route::get('users', [AuthController::class, 'users']);
        Route::post('projects', [ProjectController::class, 'store']);
        Route::put('projects/{id}', [ProjectController::class, 'update'])->whereNumber('id');
        Route::delete('projects/{id}', [ProjectController::class, 'destroy'])->whereNumber('id');
        Route::post('projects/{id}/tasks', [TaskController::class, 'store'])->whereNumber('id');
        Route::put('tasks/{id}', [TaskController::class, 'update'])->whereNumber('id');
        Route::post('tasks/{id}/close', [TaskController::class, 'close'])->whereNumber('id');
    });
});
