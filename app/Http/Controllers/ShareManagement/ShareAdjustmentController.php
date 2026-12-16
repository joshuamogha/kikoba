<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\ShareManagement\AdjustShares;
use App\Actions\ShareManagement\UndoShareReturn;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShareManagement\StoreShareAdjustmentRequest;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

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

    /**
     * Undo a return recorded by mistake.
     */
    public function undoReturn(Group $group, MemberShareTransaction $memberShareTransaction, UndoShareReturn $undo): JsonResponse
    {
        Gate::authorize('manageShareOuts', $group);
        abort_unless($memberShareTransaction->group_id === $group->id, 404);

        $undo->handle($group, $memberShareTransaction);

        return response()->json(['message' => "Return undone: {$memberShareTransaction->number_of_shares} shares are held again."]);
    }
}
