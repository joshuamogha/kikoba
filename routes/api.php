<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login');
        Route::post('password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1')->name('password.forgot');
    });

    // A person who has not confirmed their phone number yet can only do what is needed to confirm it.
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/phone/verify', [AuthController::class, 'verifyPhone'])->middleware('throttle:10,1')->name('auth.phone.verify');
        Route::post('auth/phone/resend', [AuthController::class, 'resendCode'])->middleware('throttle:5,1')->name('auth.phone.resend');
        Route::get('me', [MeController::class, 'show'])->name('me.show');

        Route::middleware('phone.verified')->group(function () {
            Route::patch('me', [MeController::class, 'update'])->name('me.update');
            Route::post('me/password', [MeController::class, 'updatePassword'])->name('me.password');
        });
    });
});
