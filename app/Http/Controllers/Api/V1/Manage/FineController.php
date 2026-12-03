<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Actions\SettingManagement\ManageMemberFine;
use App\Http\Controllers\Api\V1\Manage\Concerns\AnswersLeaders;
use App\Http\Controllers\Controller;
use App\Http\Requests\SettingManagement\StoreFinePaymentRequest;
use App\Http\Requests\SettingManagement\StoreMemberFineRequest;
use App\Http\Requests\SettingManagement\WaiveMemberFineRequest;
use App\Http\Resources\Api\V1\Manage\FineResource;
use App\Models\SettingManagement\MemberFine;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Penalties of every member: issuing, collecting and waiving them.
 */
class FineController extends Controller
{
    use AnswersLeaders;

    private const RELATIONS = ['groupMember', 'fineType'];

    public function index(Request $request, Group $group): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:pending,partial,paid,waived'], 'q' => ['nullable', 'string', 'max:100']]);
        $search = trim($request->string('q')->toString());

        return FineResource::collection($group->memberFines()->with(self::RELATIONS)
            ->when($request->integer('group_member_id') > 0, fn ($query) => $query->where('group_member_id', $request->integer('group_member_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('fine_number', 'like', "%{$search}%")
                ->orWhereHas('groupMember', fn ($member) => $member->where('name', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%"))))
            ->orderByDesc('fine_date')->orderByDesc('id')->paginate(20)->withQueryString());
    }

    public function show(Group $group, MemberFine $memberFine): JsonResponse
    {
        return $this->answer(new FineResource($memberFine->load(self::RELATIONS)), 'Fine loaded.');
    }

    /**
     * Record a penalty against a member.
     */
    public function store(StoreMemberFineRequest $request, Group $group, ManageMemberFine $fines): JsonResponse
    {
        return $this->answer(new FineResource($fines->issue($group, $request->user(), $request->validated())->load(self::RELATIONS)), 'The fine has been recorded.', 201);
    }

    public function pay(StoreFinePaymentRequest $request, Group $group, MemberFine $memberFine, ManageMemberFine $fines): JsonResponse
    {
        $fine = $this->attempt(fn () => $fines->pay($memberFine, $request->user(), $request->validated()));

        return $this->answer(new FineResource($fine->load(self::RELATIONS)), 'The payment has been recorded.');
    }

    public function waive(WaiveMemberFineRequest $request, Group $group, MemberFine $memberFine, ManageMemberFine $fines): JsonResponse
    {
        $fine = $this->attempt(fn () => $fines->waive($memberFine, $request->user(), $request->validated('waiver_reason')));

        return $this->answer(new FineResource($fine->load(self::RELATIONS)), 'The fine has been waived.');
    }
}
