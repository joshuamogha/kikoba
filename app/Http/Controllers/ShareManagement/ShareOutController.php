<?php

namespace App\Http\Controllers\ShareManagement;

use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Actions\ShareManagement\ApproveShareOut;
use App\Actions\ShareManagement\BuildShareOut;
use App\Actions\ShareManagement\CalculateShareOut;
use App\Actions\ShareManagement\PostShareOut;
use App\Actions\ShareManagement\ReverseShareOut;
use App\Actions\ShareManagement\ShareOutSettings;
use App\Actions\ShareManagement\WithdrawShareOutApproval;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShareManagement\ShareOutSettingsRequest;
use App\Http\Requests\ShareManagement\StoreShareOutRequest;
use App\Http\Requests\ShareManagement\UpdateShareOutRequest;
use App\Http\Resources\ShareManagement\ShareOutResource;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShareOutController extends Controller
{
    /**
     * Show the share outs page, or the group's share outs as JSON.
     */
    public function index(Request $request, Group $group): View|JsonResponse
    {
        Gate::authorize('view', $group);

        $canManage = Gate::allows('manageShareOuts', $group);

        if (! $request->expectsJson()) {
            return view('backend.pages.groups.share-outs.index', [
                'group' => $group,
                'canManage' => $canManage,
                'cycles' => $canManage ? $this->cyclesWithoutShareOut($group) : [],
                'funds' => ShareOutSettings::funds($group),
                'incomeTypes' => ShareOutSettings::incomeTypes($group),
                'template' => $canManage ? $group->shareOutConfiguration?->settings : null,
                'isLeader' => Gate::allows('manageSettings', $group),
            ]);
        }

        $shareOuts = $group->shareOuts()
            ->with('financialCycle:id,name,start_date,end_date')
            ->withCount('memberShareOuts')
            ->withSum('memberShareOuts as member_share_outs_sum_amount_paid', 'amount_paid')
            ->orderByDesc('calculation_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return ShareOutResource::collection($shareOuts)->response();
    }

    /**
     * Calculate the share out of a closed cycle. It starts as a draft.
     */
    public function store(StoreShareOutRequest $request, Group $group, CalculateShareOut $calculate): JsonResponse
    {
        $cycle = $group->financialCycles()->findOrFail($request->integer('financial_cycle_id'));

        if ($cycle->shareOut()->exists()) {
            return $this->failure('financial_cycle_id', 'This cycle already has a share out.');
        }

        $shareOut = $calculate->handle($cycle, $request->user(), $request->settings(), $request->input('calculation_date'));
        $this->saveTemplate($request, $group);

        return response()->json([
            'message' => 'Share out calculated. Review the preview, then approve it.',
            'url' => route('groups.share-outs.show', [$group, $shareOut]),
        ], 201);
    }

    /**
     * Show a share out page, or its totals with the member rows the viewer may see as JSON.
     */
    public function show(Request $request, Group $group, ShareOut $shareOut, BuildShareOut $build, BuildCashReconciliation $cash): View|JsonResponse
    {
        Gate::authorize('view', $group);

        $canManage = Gate::allows('manageShareOuts', $group);

        if (! $request->expectsJson()) {
            return view('backend.pages.groups.share-outs.show', [
                'group' => $group,
                'shareOut' => $shareOut,
                'canManage' => $canManage,
                'funds' => ShareOutSettings::funds($group),
                'incomeTypes' => ShareOutSettings::incomeTypes($group),
                'paymentMethods' => $group->paymentMethods()->where('is_active', true)->orderBy('display_order')->get(['id', 'name']),
                'isLeader' => Gate::allows('manageSettings', $group),
            ]);
        }

        // Only people who manage share outs see everyone's figures; a member sees their own row.
        $shareOut->load([
            'financialCycle:id,name,start_date,end_date',
            'memberShareOuts' => fn ($query) => $query
                ->with(['groupMember', 'shareOutPayments' => fn ($payments) => $payments->with('paymentMethod:id,name')->orderBy('payment_date')->orderBy('id')])
                ->when(! $canManage, fn ($rows) => $rows->whereHas('groupMember', fn ($member) => $member->where('user_id', $request->user()->id)))
                ->orderBy('group_member_id'),
        ]);

        if ($shareOut->status === ShareOut::POSTED) {
            $shareOut->memberShareOuts->each(fn (MemberShareOut $row) => $row->blocked_reason = $row->payoutBlock($shareOut));
        }

        $resource = new ShareOutResource($shareOut);

        if ($canManage) {
            $shareOut->load(['calculator:id,name', 'approver:id,name', 'poster:id,name', 'reverser:id,name', 'events' => fn ($query) => $query->with('user:id,name')->orderBy('id')]);

            $resource->additional(['reconciliation' => $this->reconciliation($shareOut, $cash), 'is_stale' => $shareOut->status === ShareOut::PREVIEWED
                && BuildShareOut::fingerprint($build->handle($shareOut->financialCycle()->firstOrFail(), $shareOut->settings)) !== $shareOut->fingerprint]);
        }

        return $resource->response();
    }

    /**
     * Recalculate a draft share out with the latest figures.
     */
    public function update(UpdateShareOutRequest $request, Group $group, ShareOut $shareOut, CalculateShareOut $calculate): JsonResponse
    {
        $calculate->handle($shareOut->financialCycle, $request->user(), $request->settings(), $request->input('calculation_date'));
        $this->saveTemplate($request, $group);

        return response()->json(['message' => 'Share out recalculated.']);
    }

    /**
     * Approve a previewed share out: its figures are frozen. Nothing is recorded until it is posted.
     */
    public function approve(Request $request, Group $group, ShareOut $shareOut, ApproveShareOut $approve): JsonResponse
    {
        $this->authorizeApprover($request, $group, $shareOut);

        if ($shareOut->status === ShareOut::PREVIEWED && $shareOut->settings['separate_approver'] && $shareOut->calculated_by === $request->user()->id) {
            return $this->failure('status', 'A different person from the one who calculated this share out must approve it.');
        }

        $approve->handle($shareOut, $request->user());

        return response()->json(['message' => 'Share out approved. Post it to record the returns and deductions.']);
    }

    /**
     * Record the share returns and deductions of an approved share out.
     */
    public function post(Request $request, Group $group, ShareOut $shareOut, PostShareOut $post): JsonResponse
    {
        $this->authorizeApprover($request, $group, $shareOut);

        $post->handle($shareOut, $request->user());

        return response()->json(['message' => 'Share out posted. Members can now be paid.']);
    }

    /**
     * Take back an approval that is not posted yet.
     */
    public function withdraw(Request $request, Group $group, ShareOut $shareOut, WithdrawShareOutApproval $withdraw): JsonResponse
    {
        $this->authorizeApprover($request, $group, $shareOut);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $withdraw->handle($shareOut, $request->user(), $data['reason']);

        return response()->json(['message' => 'Approval withdrawn. Recalculate before approving again.']);
    }

    /**
     * Undo a posted share out.
     */
    public function reverse(Request $request, Group $group, ShareOut $shareOut, ReverseShareOut $reverse): JsonResponse
    {
        $this->authorizeApprover($request, $group, $shareOut);

        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];

        $reverse->handle($shareOut, $request->user(), $reason);

        return response()->json(['message' => 'Share out reversed. The cycle can be calculated again.']);
    }

    /**
     * Delete a share out that is not approved, so it can be calculated again.
     */
    public function destroy(Request $request, Group $group, ShareOut $shareOut): JsonResponse
    {
        Gate::authorize('manageShareOuts', $group);
        abort_unless($shareOut->settings === null || ShareOutSettings::userHolds($request->user(), $group, $shareOut->settings['preparer_roles']), 403);

        if (! $shareOut->isOpen()) {
            return $this->failure('status', 'An approved share out cannot be deleted.');
        }

        $shareOut->delete();

        return response()->json(['message' => 'Share out deleted.']);
    }

    /**
     * The checks that the figures add up, and the cash available against what is still unpaid.
     *
     * @return array{checks: array<int, array{label: string, parts: float, total: float, ok: bool}>, cash_available: float, unpaid: float}
     */
    private function reconciliation(ShareOut $shareOut, BuildCashReconciliation $cash): array
    {
        $rows = $shareOut->memberShareOuts;
        $sum = fn (string $column): int => $rows->sum(fn (MemberShareOut $row) => Money::cents($row->{$column}));
        $check = fn (string $label, int $parts, int $total): array => ['label' => $label, 'parts' => $parts / 100, 'total' => $total / 100, 'ok' => $parts === $total];

        return [
            'checks' => [
                $check('Capital returned + carried forward = capital settled', $sum('share_value') + $sum('capital_carried'), Money::cents($shareOut->total_share_value) + Money::cents($shareOut->total_capital_carried)),
                $check('Profit allocated + undistributed = profit pool', $sum('profit_amount') + Money::cents($shareOut->undistributed_profit), Money::cents($shareOut->distributable_profit)),
                $check('Shared income given out + undistributed = income to share', $sum('shared_income') + Money::cents($shareOut->undistributed_income), Money::cents($shareOut->total_shared_income)),
                $check('Net payable + rounding difference = amount to pay', $sum('net_payable') + Money::cents($shareOut->rounding_difference), $sum('payout_amount')),
                $check('Net payout + loan and fine deductions = gross entitlement', $sum('net_payable') + $sum('loan_deduction') + $sum('fine_deduction'), $sum('total_savings') + $sum('share_value') + $sum('profit_amount') + $sum('other_entitlements') + $sum('shared_income')),
            ],
            'cash_available' => (float) $cash->handle($shareOut->group, null, null, null)['balance'],
            'unpaid' => $shareOut->status === ShareOut::REVERSED ? 0.0 : ($sum('payout_amount') - $sum('amount_paid')) / 100,
        ];
    }

    /**
     * Approving, posting and withdrawing need one of the roles the share out's settings name as approvers.
     */
    private function authorizeApprover(Request $request, Group $group, ShareOut $shareOut): void
    {
        Gate::authorize('manageShareOuts', $group);

        abort_unless($shareOut->settings === null || ShareOutSettings::userHolds($request->user(), $group, $shareOut->settings['approver_roles']), 403, 'Your role may not approve share outs for this group.');
    }

    /**
     * Keep the settings as the group's template, only when the person asked for it. What belongs to one cycle is left out.
     */
    private function saveTemplate(ShareOutSettingsRequest $request, Group $group): void
    {
        if ($request->boolean('save_as_template') && $request->has('settings')) {
            $group->shareOutConfiguration()->updateOrCreate([], [
                'settings' => Arr::except($request->settings(), ShareOutSettings::CYCLE_ONLY),
                'saved_by' => $request->user()->id,
            ]);
        }
    }

    /**
     * Closed cycles that have no share out yet.
     *
     * @return array<int, array{value: int, label: string}>
     */
    private function cyclesWithoutShareOut(Group $group): array
    {
        return $group->financialCycles()
            ->where('status', 'closed')
            ->whereDoesntHave('shareOut')
            ->orderByDesc('cycle_number')
            ->get(['id', 'name', 'start_date', 'end_date'])
            ->map(fn ($cycle) => ['value' => $cycle->id, 'label' => "{$cycle->name} ({$cycle->start_date->toDateString()} – {$cycle->end_date->toDateString()})", 'end_date' => $cycle->end_date->toDateString()])
            ->all();
    }

    private function failure(string $field, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }
}
