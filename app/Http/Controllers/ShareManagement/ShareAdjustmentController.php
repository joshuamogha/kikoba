<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\ShareManagement\AdjustShares;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShareManagement\StoreShareAdjustmentRequest;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;

class ShareAdjustmentController extends Controller
{
    /**
     * Return or reverse shares of one purchase.
     */
    public function store(StoreShareAdjustmentRequest $request, Group $group, MemberShareTransaction $memberShareTransaction, AdjustShares $adjust): JsonResponse
    {
        $adjustment = $adjust->handle($group, $memberShareTransaction, $request->validated(), $request->user());

        return response()->json([
            'message' => $adjustment->transaction_type === MemberShareTransaction::RETURN
                ? "{$adjustment->number_of_shares} shares returned."
                : "{$adjustment->number_of_shares} shares reversed.",
        ], 201);
    }
}
