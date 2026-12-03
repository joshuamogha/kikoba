<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\GuarantorRequestController;
use App\Http\Controllers\Api\V1\LoanApplicationController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\LoanProductController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberDirectoryController;
use App\Http\Controllers\Api\V1\MemberRecordsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SummaryController;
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

            Route::post('me/devices', [DeviceController::class, 'store'])->middleware('throttle:20,1')->name('me.devices.store');
            Route::delete('me/devices', [DeviceController::class, 'destroy'])->name('me.devices.destroy');

            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

            Route::get('groups', [GroupController::class, 'index'])->name('groups.index');

            // Everything about the signed in person inside one group they belong to. The member is never taken from the request.
            Route::prefix('groups/{group}')->middleware('group.member')->name('groups.')->group(function () {
                Route::get('cycles', [GroupController::class, 'cycles'])->name('cycles');
                Route::get('me/summary', [SummaryController::class, 'show'])->name('me.summary');
                Route::get('me/contributions', [MemberRecordsController::class, 'contributions'])->name('me.contributions');
                Route::get('me/shares', [MemberRecordsController::class, 'shares'])->name('me.shares');
                Route::get('me/fines', [MemberRecordsController::class, 'fines'])->name('me.fines');
                Route::get('me/share-outs', [MemberRecordsController::class, 'shareOuts'])->name('me.share-outs');
                Route::get('me/statement', [MemberRecordsController::class, 'statement'])->name('me.statement');
                Route::get('me/statement.pdf', [MemberRecordsController::class, 'statementPdf'])->name('me.statement-pdf');

                Route::get('loan-products', [LoanProductController::class, 'index'])->name('loan-products');
                Route::get('loan-preview', [LoanProductController::class, 'preview'])->name('loan-preview');
                Route::get('members/search', [MemberDirectoryController::class, 'index'])->middleware('throttle:30,1')->name('members.search');

                Route::get('me/loans', [LoanController::class, 'index'])->name('me.loans');
                Route::get('me/loans/{loan}', [LoanController::class, 'show'])->whereNumber('loan')->name('me.loans.show');
                Route::get('me/loan-applications', [LoanApplicationController::class, 'index'])->name('me.loan-applications');
                Route::post('me/loan-applications', [LoanApplicationController::class, 'store'])->middleware('throttle:10,1')->name('me.loan-applications.store');
                Route::patch('me/loan-applications/{loanApplication}/cancel', [LoanApplicationController::class, 'cancel'])->whereNumber('loanApplication')->name('me.loan-applications.cancel');
                Route::post('me/loan-applications/{loanApplication}/guarantors', [LoanApplicationController::class, 'addGuarantor'])->whereNumber('loanApplication')->name('me.loan-applications.guarantors');
                Route::get('me/guarantor-requests', [GuarantorRequestController::class, 'index'])->name('me.guarantor-requests');
                Route::patch('me/guarantor-requests/{guarantorRequest}/respond', [GuarantorRequestController::class, 'respond'])->whereNumber('guarantorRequest')->name('me.guarantor-requests.respond');
            });
        });
    });
});
