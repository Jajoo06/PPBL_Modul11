<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CrimeCategoryController;
use App\Http\Controllers\CrimeReportController;
use Illuminate\Support\Facades\Route;

// Publik (tanpa token)
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::get('/categories', [CrimeCategoryController::class, 'index']);
Route::get('/categories/{id}', [CrimeCategoryController::class, 'show']);

Route::get('/reports', [CrimeReportController::class, 'index']);
Route::get('/reports/{id}', [CrimeReportController::class, 'show']);
Route::get('/reports/{id}/bukti', [CrimeReportController::class, 'bukti']);

// Wajib membawa token
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::post('/categories', [CrimeCategoryController::class, 'store']);
    Route::patch('/categories/{id}', [CrimeCategoryController::class, 'update']);
    Route::delete('/categories/{id}', [CrimeCategoryController::class, 'destroy']);

    Route::post('/reports', [CrimeReportController::class, 'store']);
    Route::patch('/reports/{id}', [CrimeReportController::class, 'update']);
    Route::delete('/reports/{id}', [CrimeReportController::class, 'destroy']);
});
