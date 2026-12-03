<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\Manage\Concerns\RunsWebActions;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReportManagement\CashReconciliationController;
use App\Http\Controllers\ReportManagement\GroupStatementController;
use App\Http\Controllers\ReportManagement\MonthlyGridReportController;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;

/**
 * The group's reports as figures: the totals, the group statement, the cash reconciliation and the monthly grids. Pass
 * financial_cycle_id to look at one cycle.
 */
class ReportController extends Controller
{
    use RunsWebActions;

    public function dashboard(Group $group): JsonResponse
    {
        return $this->viaWeb(DashboardController::class, 'index');
    }

    public function statement(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupStatementController::class, 'index');
    }

    public function cash(Group $group): JsonResponse
    {
        return $this->viaWeb(CashReconciliationController::class, 'index');
    }

    public function monthlyContributions(Group $group): JsonResponse
    {
        return $this->viaWeb(MonthlyGridReportController::class, 'contributions');
    }

    public function monthlyShares(Group $group): JsonResponse
    {
        return $this->viaWeb(MonthlyGridReportController::class, 'shares');
    }
}
