<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\Manage\Concerns\RunsWebActions;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ShareManagement\ShareOutController as WebShareOutController;
use App\Http\Controllers\ShareManagement\ShareOutPaymentController;
use App\Models\ShareManagement\ShareOut;
use App\Models\ShareManagement\ShareOutPayment;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;

/**
 * Share-outs: calculating, approving, posting and paying out the group's savings at the end of a cycle.
 */
class ShareOutController extends Controller
{
    use RunsWebActions;

    public function index(Group $group): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'index', ['group' => $group]);
    }

    public function show(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'show', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function store(Group $group): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'store', ['group' => $group]);
    }

    public function update(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'update', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function destroy(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'destroy', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function approve(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'approve', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function withdraw(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'withdraw', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function post(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'post', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function reverse(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(WebShareOutController::class, 'reverse', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function pay(Group $group, ShareOut $shareOut): JsonResponse
    {
        return $this->viaWeb(ShareOutPaymentController::class, 'store', ['group' => $group, 'shareOut' => $shareOut]);
    }

    public function reversePayment(Group $group, ShareOut $shareOut, ShareOutPayment $shareOutPayment): JsonResponse
    {
        abort_unless($shareOutPayment->memberShareOut->share_out_id === $shareOut->id, 404);

        return $this->viaWeb(ShareOutPaymentController::class, 'reverse', ['group' => $group, 'shareOut' => $shareOut, 'shareOutPayment' => $shareOutPayment]);
    }
}
