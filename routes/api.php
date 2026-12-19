<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\GuarantorRequestController;
use App\Http\Controllers\Api\V1\LoanApplicationController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\LoanProductController;
use App\Http\Controllers\Api\V1\Manage\ContributionController as ManageContributionController;
use App\Http\Controllers\Api\V1\Manage\CycleController as ManageCycleController;
use App\Http\Controllers\Api\V1\Manage\ExpenseController as ManageExpenseController;
use App\Http\Controllers\Api\V1\Manage\FineController as ManageFineController;
use App\Http\Controllers\Api\V1\Manage\IncomeController as ManageIncomeController;
use App\Http\Controllers\Api\V1\Manage\LoanApplicationController as ManageLoanApplicationController;
use App\Http\Controllers\Api\V1\Manage\LoanController as ManageLoanController;
use App\Http\Controllers\Api\V1\Manage\MemberController as ManageMemberController;
use App\Http\Controllers\Api\V1\Manage\OverviewController as ManageOverviewController;
use App\Http\Controllers\Api\V1\Manage\RepaymentController as ManageRepaymentController;
use App\Http\Controllers\Api\V1\Manage\ReportController as ManageReportController;
use App\Http\Controllers\Api\V1\Manage\RoleController as ManageRoleController;
use App\Http\Controllers\Api\V1\Manage\ShareController as ManageShareController;
use App\Http\Controllers\Api\V1\Manage\ShareOutController as ManageShareOutController;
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
            Route::delete('me', [MeController::class, 'destroy'])->middleware('throttle:5,1')->name('me.destroy');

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

                // What leaders and the Treasurer do for the whole group. Each block asks for the role that the website asks for.
                Route::prefix('manage')->name('manage.')->middleware('idempotent')->group(function () {
                    Route::get('abilities', [ManageOverviewController::class, 'abilities'])->name('abilities');

                    Route::middleware('group.can:managePayments')->group(function () {
                        Route::get('pending', [ManageOverviewController::class, 'pending'])->name('pending');
                        Route::get('options', [ManageOverviewController::class, 'options'])->name('options');

                        Route::get('contributions', [ManageContributionController::class, 'index'])->name('contributions');
                        Route::post('contributions', [ManageContributionController::class, 'store'])->middleware('throttle:60,1')->name('contributions.store');
                        Route::post('contributions/bulk', [ManageContributionController::class, 'storeMany'])->name('contributions.bulk');
                        Route::post('contributions/approve-many', [ManageContributionController::class, 'approveMany'])->name('contributions.approve-many');
                        Route::get('contributions/{contribution}', [ManageContributionController::class, 'show'])->whereNumber('contribution')->name('contributions.show');
                        Route::put('contributions/{contribution}', [ManageContributionController::class, 'update'])->whereNumber('contribution')->name('contributions.update');
                        Route::delete('contributions/{contribution}', [ManageContributionController::class, 'destroy'])->whereNumber('contribution')->name('contributions.destroy');
                        Route::patch('contributions/{contribution}/approve', [ManageContributionController::class, 'approve'])->whereNumber('contribution')->name('contributions.approve');

                        Route::get('fines', [ManageFineController::class, 'index'])->name('fines');
                        Route::post('fines', [ManageFineController::class, 'store'])->name('fines.store');
                        Route::get('fines/{member_fine}', [ManageFineController::class, 'show'])->whereNumber('member_fine')->name('fines.show');
                        Route::post('fines/{member_fine}/payments', [ManageFineController::class, 'pay'])->whereNumber('member_fine')->name('fines.pay');
                        Route::patch('fines/{member_fine}/waive', [ManageFineController::class, 'waive'])->whereNumber('member_fine')->name('fines.waive');

                        Route::get('financial-cycles', [ManageCycleController::class, 'index'])->name('cycles');
                        Route::post('financial-cycles', [ManageCycleController::class, 'store'])->name('cycles.store');
                        Route::put('financial-cycles/{financial_cycle}', [ManageCycleController::class, 'update'])->whereNumber('financial_cycle')->name('cycles.update');
                        Route::patch('financial-cycles/{financial_cycle}/open', [ManageCycleController::class, 'open'])->whereNumber('financial_cycle')->name('cycles.open');
                        Route::patch('financial-cycles/{financial_cycle}/close', [ManageCycleController::class, 'close'])->whereNumber('financial_cycle')->name('cycles.close');
                        Route::delete('financial-cycles/{financial_cycle}', [ManageCycleController::class, 'destroy'])->whereNumber('financial_cycle')->name('cycles.destroy');

                        Route::get('expenses', [ManageExpenseController::class, 'index'])->name('expenses');
                        Route::post('expenses', [ManageExpenseController::class, 'store'])->name('expenses.store');
                        Route::patch('expenses/{group_expense}/approve', [ManageExpenseController::class, 'approve'])->whereNumber('group_expense')->name('expenses.approve');
                        Route::patch('expenses/{group_expense}/pay', [ManageExpenseController::class, 'pay'])->whereNumber('group_expense')->name('expenses.pay');

                        Route::get('incomes', [ManageIncomeController::class, 'index'])->name('incomes');
                        Route::post('incomes', [ManageIncomeController::class, 'store'])->name('incomes.store');
                        Route::patch('incomes/{group_income}/approve', [ManageIncomeController::class, 'approve'])->whereNumber('group_income')->name('incomes.approve');

                        Route::get('reports/dashboard', [ManageReportController::class, 'dashboard'])->name('reports.dashboard');
                        Route::get('reports/group-statement', [ManageReportController::class, 'statement'])->name('reports.group-statement');
                        Route::get('reports/cash-reconciliation', [ManageReportController::class, 'cash'])->name('reports.cash-reconciliation');
                        Route::get('reports/monthly-contributions', [ManageReportController::class, 'monthlyContributions'])->name('reports.monthly-contributions');
                        Route::get('reports/monthly-shares', [ManageReportController::class, 'monthlyShares'])->name('reports.monthly-shares');

                        Route::get('shares', [ManageShareController::class, 'index'])->name('shares');
                        Route::post('shares', [ManageShareController::class, 'store'])->name('shares.store');
                        Route::post('shares/{member_share_transaction}/adjustments', [ManageShareController::class, 'adjust'])->whereNumber('member_share_transaction')->name('shares.adjust');
                    });

                    Route::middleware('group.can:manageLoans')->group(function () {
                        Route::get('loan-applications', [ManageLoanApplicationController::class, 'index'])->name('loan-applications');
                        Route::post('loan-applications/record', [ManageLoanApplicationController::class, 'record'])->name('loan-applications.record');
                        Route::get('loan-applications/{loan_application}', [ManageLoanApplicationController::class, 'show'])->whereNumber('loan_application')->name('loan-applications.show');
                        Route::patch('loan-applications/{loan_application}/approve', [ManageLoanApplicationController::class, 'approve'])->whereNumber('loan_application')->name('loan-applications.approve');
                        Route::patch('loan-applications/{loan_application}/reject', [ManageLoanApplicationController::class, 'reject'])->whereNumber('loan_application')->name('loan-applications.reject');
                        Route::patch('loan-applications/{loan_application}/cancel', [ManageLoanApplicationController::class, 'cancel'])->whereNumber('loan_application')->name('loan-applications.cancel');

                        Route::get('loans', [ManageLoanController::class, 'index'])->name('loans');
                        Route::post('loans', [ManageLoanController::class, 'store'])->name('loans.store');
                        Route::get('loans/{loan}', [ManageLoanController::class, 'show'])->whereNumber('loan')->name('loans.show');

                        Route::get('loan-repayments', [ManageRepaymentController::class, 'index'])->name('repayments');
                        Route::post('loan-repayments', [ManageRepaymentController::class, 'store'])->name('repayments.store');
                        Route::put('loan-repayments/{loan_repayment}', [ManageRepaymentController::class, 'update'])->whereNumber('loan_repayment')->name('repayments.update');
                        Route::delete('loan-repayments/{loan_repayment}', [ManageRepaymentController::class, 'destroy'])->whereNumber('loan_repayment')->name('repayments.destroy');
                        Route::patch('loan-repayments/{loan_repayment}/approve', [ManageRepaymentController::class, 'approve'])->whereNumber('loan_repayment')->name('repayments.approve');
                    });

                    Route::middleware('group.can:manageMembers')->group(function () {
                        Route::get('members', [ManageMemberController::class, 'index'])->name('members');
                        Route::get('members/lookup', [ManageMemberController::class, 'lookup'])->middleware('throttle:20,1')->name('members.lookup');
                        Route::post('members', [ManageMemberController::class, 'store'])->name('members.store');
                        Route::put('members/{group_member}', [ManageMemberController::class, 'update'])->whereNumber('group_member')->name('members.update');
                        Route::delete('members/{group_member}', [ManageMemberController::class, 'destroy'])->whereNumber('group_member')->name('members.destroy');
                        Route::patch('members/{group_member}/status', [ManageMemberController::class, 'updateStatus'])->whereNumber('group_member')->name('members.status');
                        Route::patch('members/{group_member}/link', [ManageMemberController::class, 'link'])->whereNumber('group_member')->name('members.link');
                    });

                    Route::middleware('group.can:manageRoles')->group(function () {
                        Route::get('roles', [ManageRoleController::class, 'index'])->name('roles');
                        Route::post('roles', [ManageRoleController::class, 'store'])->name('roles.store');
                        Route::put('roles/{group_role}', [ManageRoleController::class, 'update'])->whereNumber('group_role')->name('roles.update');
                        Route::delete('roles/{group_role}', [ManageRoleController::class, 'destroy'])->whereNumber('group_role')->name('roles.destroy');
                        Route::post('members/{group_member}/roles', [ManageRoleController::class, 'assign'])->whereNumber('group_member')->name('members.roles.store');
                        Route::delete('members/{group_member}/roles/{group_member_role}', [ManageRoleController::class, 'remove'])->whereNumber(['group_member', 'group_member_role'])->name('members.roles.destroy');
                    });

                    Route::middleware('group.can:manageShareOuts')->group(function () {
                        Route::get('share-outs', [ManageShareOutController::class, 'index'])->name('share-outs');
                        Route::post('share-outs', [ManageShareOutController::class, 'store'])->name('share-outs.store');
                        Route::get('share-outs/{share_out}', [ManageShareOutController::class, 'show'])->whereNumber('share_out')->name('share-outs.show');
                        Route::put('share-outs/{share_out}', [ManageShareOutController::class, 'update'])->whereNumber('share_out')->name('share-outs.update');
                        Route::delete('share-outs/{share_out}', [ManageShareOutController::class, 'destroy'])->whereNumber('share_out')->name('share-outs.destroy');
                        Route::patch('share-outs/{share_out}/approve', [ManageShareOutController::class, 'approve'])->whereNumber('share_out')->name('share-outs.approve');
                        Route::patch('share-outs/{share_out}/withdraw', [ManageShareOutController::class, 'withdraw'])->whereNumber('share_out')->name('share-outs.withdraw');
                        Route::patch('share-outs/{share_out}/post', [ManageShareOutController::class, 'post'])->whereNumber('share_out')->name('share-outs.post');
                        Route::patch('share-outs/{share_out}/reverse', [ManageShareOutController::class, 'reverse'])->whereNumber('share_out')->name('share-outs.reverse');
                        Route::post('share-outs/{share_out}/payments', [ManageShareOutController::class, 'pay'])->whereNumber('share_out')->name('share-outs.payments.store');
                        Route::patch('share-outs/{share_out}/payments/{share_out_payment}/reverse', [ManageShareOutController::class, 'reversePayment'])->whereNumber(['share_out', 'share_out_payment'])->name('share-outs.payments.reverse');
                    });
                });
            });
        });
    });
});
