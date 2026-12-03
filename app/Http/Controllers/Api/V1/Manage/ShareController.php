<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\Manage\Concerns\RunsWebActions;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ShareManagement\GroupShareController;
use App\Http\Controllers\ShareManagement\ShareAdjustmentController;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;

/**
 * Member shares: holdings, recording a purchase and adjusting one.
 */
class ShareController extends Controller
{
    use RunsWebActions;

    public function index(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupShareController::class, 'index', ['group' => $group]);
    }

    public function store(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupShareController::class, 'store', ['group' => $group]);
    }

    public function adjust(Group $group, MemberShareTransaction $memberShareTransaction): JsonResponse
    {
        return $this->viaWeb(ShareAdjustmentController::class, 'store', ['group' => $group, 'memberShareTransaction' => $memberShareTransaction]);
    }
}
