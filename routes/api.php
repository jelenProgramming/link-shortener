<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\LinkController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1'); // 10 tries a minute, slows down password guessing

// creating a link and looking at its stats stay public, same as bit.ly
Route::post('/links', [LinkController::class, 'store'])->middleware('throttle:30,1');
Route::get('/links/{link:slug}', [LinkController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/links', [LinkController::class, 'index']);
    Route::delete('/links/{link:slug}', [LinkController::class, 'destroy']);
});
