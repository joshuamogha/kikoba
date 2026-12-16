<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\PaymentManagement\ApproveContribution;
use App\Actions\PaymentManagement\DeleteContribution;
use App\Actions\PaymentManagement\RecordContribution;
use App\Actions\PaymentManagement\UpdateContribution;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentManagement\StoreContributionRequest;
use App\Http\Requests\PaymentManagement\StoreManyContributionsRequest;
use App\Http\Requests\PaymentManagement\UpdateContributionRequest;
use App\Http\Resources\Api\V1\Manage\ContributionResource;
use App\Models\PaymentManagement\Contribution;
use App\Models\UserManagement\Group;
use App\Support\BillingPeriod;
use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Contributions of every member, for leaders and the Treasurer. Recording and approving go through the same actions as the website.
 */
class ContributionController extends Controller
{
    use AnswersLeaders;

    private const RELATIONS = ['groupMember', 'paymentMethod', 'contributionItems.groupFund', 'financialCycle:id,name,status', 'receiver:id,name', 'approver:id,name', 'shareTransactions:id,contribution_id'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:pending,approved'], 'q' => ['nullable', 'string', 'max:100']]);

        return ContributionResource::collection(
            $this->filtered($request, $group)->with(self::RELATIONS)->paginate(20)->withQueryString()
        )->additional(['totals' => [
            'count' => $this->filtered($request, $group)->reorder()->count(),
            'amount' => Money::decimal(Money::cents($this->filtered($request, $group)->reorder()->sum('total_amount'))),
        ]]);
    }

    public function show(Group $group, Contribution $contribution): JsonResponse
    {
        return $this->answer(new ContributionResource($contribution->load(self::RELATIONS)), 'Contribution loaded.');
    }

    public function store(StoreContributionRequest $request, Group $group, RecordContribution $record): JsonResponse
    {
        $date = Carbon::parse($request->validated('contribution_date'));
        $contribution = $record->handle($group, $request->user(), $date, BillingPeriod::start($request->validated('period'), $date), $request->safe()->except(['items', 'period']), $request->validated('items'));

        return $this->answer(new ContributionResource($contribution->load(self::RELATIONS)), 'Contribution recorded.', 201);
    }

    /**
     * One pending contribution for each member of the list, with the same date, month and payment method.
     */
    public function storeMany(StoreManyContributionsRequest $request, Group $group, RecordContribution $record): JsonResponse
    {
        $date = Carbon::parse($request->validated('contribution_date'));
        $period = BillingPeriod::start($request->validated('period'), $date);

        $contributions = DB::transaction(fn (): array => collect($request->validated('rows'))->map(fn (array $row): Contribution => $record->handle(
            $group, $request->user(), $date, $period,
            ['group_member_id' => $row['group_member_id'], 'payment_method_id' => $request->validated('payment_method_id'), 'contribution_date' => $request->validated('contribution_date'), 'external_reference' => $row['external_reference'] ?? null],
            $row['items'],
        ))->all());

        return response()->json(['message' => count($contributions).' contributions recorded.', 'data' => ['count' => count($contributions), 'ids' => array_column($contributions, 'id')]], 201);
    }

    public function update(UpdateContributionRequest $request, Group $group, Contribution $contribution, UpdateContribution $update): JsonResponse
    {
        $date = Carbon::parse($request->validated('contribution_date'));

        $contribution = $this->attempt(fn () => $update->handle(
            $contribution, $request->user(), BillingPeriod::start($request->validated('period'), $date),
            $request->safe()->only(['group_member_id', 'payment_method_id', 'contribution_date', 'external_reference', 'notes', 'financial_cycle_id']), $request->validated('items'),
        ));

        return $this->answer(new ContributionResource($contribution->load(self::RELATIONS)), 'Contribution updated.');
    }

    public function destroy(Group $group, Contribution $contribution, DeleteContribution $delete): JsonResponse
    {
        $this->attempt(fn () => $delete->handle($contribution));

        return response()->json(['message' => 'Contribution deleted.']);
    }

    public function approve(Request $request, Group $group, Contribution $contribution, ApproveContribution $approve): JsonResponse
    {
        $this->attempt(fn () => $approve->handle($contribution, $request->user()));

        return $this->answer(new ContributionResource($contribution->load(self::RELATIONS)), 'Contribution approved.');
    }

    /**
     * Approve several pending contributions at once. Ones that are not pending, or whose shares do not fit, are skipped.
     */
    public function approveMany(Request $request, Group $group, ApproveContribution $approve): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'distinct']])['ids'];
        $approved = 0;

        $group->contributions()->whereIn('id', $ids)->where('status', 'pending')->orderBy('id')->each(function (Contribution $contribution) use ($request, $approve, &$approved): void {
            try {
                $approve->handle($contribution, $request->user());
                $approved++;
            } catch (InvalidArgumentException) {
                // Its shares do not fit: it stays pending and counts as skipped.
            }
        });

        return response()->json(['message' => "{$approved} approved.", 'data' => ['approved' => $approved, 'skipped' => count($ids) - $approved]]);
    }

    /**
     * @return HasMany<Contribution, Group>
     */
    private function filtered(Request $request, Group $group): HasMany
    {
        $search = trim($request->string('q')->toString());
        $month = BillingPeriod::monthFilter($request->string('month')->toString());

        return $group->contributions()
            ->when($request->integer('group_member_id') > 0, fn ($query) => $query->where('group_member_id', $request->integer('group_member_id')))
            ->when($request->integer('financial_cycle_id') > 0, fn ($query) => $query->where('financial_cycle_id', $request->integer('financial_cycle_id')))
            ->when($request->integer('group_fund_id') > 0, fn ($query) => $query->whereHas('contributionItems', fn ($item) => $item->where('group_fund_id', $request->integer('group_fund_id'))))
            ->when($month !== null, fn ($query) => $query->whereHas('contributionItems', fn ($item) => $item->whereBetween('period_start', $month)))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('contribution_number', 'like', "%{$search}%")
                ->orWhereHas('groupMember', fn ($member) => $member->where('name', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%"))))
            ->orderByDesc('contribution_date')
            ->orderByDesc('id');
    }
}
