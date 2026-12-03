<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanApplication;
use App\Models\LoanManagement\LoanGuarantor;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-04-15');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair, ['name' => 'Umoja']);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->friend = User::factory()->create();
    $this->friendMember = addMemberTo($this->group, $this->friend);
    $this->product = createLoanProductFor($this->group);
    $this->url = fn (string $name, array $parameters = []) => route("api.v1.groups.{$name}", [$this->group->id, ...$parameters]);
    $this->application = fn (array $overrides = []) => ['loan_product_id' => $this->product->id, 'requested_amount' => 100000, 'duration_months' => 3, 'purpose' => 'Biashara', ...$overrides];
});

function lendTo($member, int $amount = 100000): Loan
{
    return app(RecordExistingLoan::class)->handle(
        test()->group, test()->product, test()->chair,
        ['group_member_id' => $member->id, 'requested_amount' => $amount, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse('2026-03-01'), Carbon::parse('2026-03-01'),
    )[1];
}

test('the loan products list only active ones, with their loan ranges', function () {
    $this->product->loanProductRanges()->create(['minimum_amount' => 10000, 'maximum_amount' => 500000, 'duration_months' => 6]);
    createLoanProductFor($this->group, ['name' => 'Old product', 'status' => 'inactive']);

    Sanctum::actingAs($this->plain);

    $rows = $this->getJson(($this->url)('loan-products'))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['name' => 'Emergency Loan', 'minimum_amount' => '10000.00', 'maximum_amount' => '1000000.00'])
        ->and($rows[0]['ranges'])->toBe([['minimum_amount' => '10000.00', 'maximum_amount' => '500000.00', 'duration_months' => 6]]);
});

test('the preview gives the term and the end date, or says in English what is missing', function () {
    Sanctum::actingAs($this->plain);
    $preview = fn (array $query) => $this->getJson(($this->url)('loan-preview').'?'.http_build_query(['loan_product_id' => $this->product->id, ...$query]));

    $preview(['amount' => 100000, 'duration_months' => 3])->assertOk()
        ->assertJsonPath('data.term_months', 3)->assertJsonPath('data.end_date', $this->product->endDateFor(3, today())->toDateString())->assertJsonPath('data.message', null);

    $preview(['amount' => 100000])->assertOk()->assertJsonPath('data.term_months', null)->assertJsonPath('data.message', 'Enter the duration.');
});

test('a person applies for themselves, whatever member the request names', function () {
    Sanctum::actingAs($this->plain);

    $this->postJson(($this->url)('me.loan-applications.store'), ($this->application)(['group_member_id' => $this->friendMember->id]))
        ->assertCreated()
        ->assertJsonPath('message', 'Your loan application has been submitted.')
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.requested_amount', '100000.00')
        ->assertJsonPath('data.duration_months', 3);

    expect(LoanApplication::query()->sole())->group_member_id->toBe($this->member->id)->financial_cycle_id->not->toBeNull();
});

test('an application that does not fit the product or the person is refused in English', function () {
    Sanctum::actingAs($this->plain);
    $apply = fn (array $overrides) => $this->postJson(($this->url)('me.loan-applications.store'), ($this->application)($overrides));

    $apply(['requested_amount' => 500])->assertUnprocessable()->assertJsonPath('errors.requested_amount.0', 'The amount is outside this product\'s limits.');
    $apply(['duration_months' => null])->assertUnprocessable()->assertJsonPath('errors.duration_months.0', 'The duration is required.');
    $apply(['duration_months' => 40])->assertUnprocessable()->assertJsonPath('errors.duration_months.0', 'The duration must be between 1 and 12 months.');
    $apply(['purpose' => ''])->assertUnprocessable()->assertJsonPath('errors.purpose.0', 'The purpose field is required.');
    $apply(['loan_product_id' => 9999])->assertUnprocessable()->assertJsonValidationErrors('loan_product_id');

    $apply([])->assertCreated();
    $apply([])->assertUnprocessable()->assertJsonPath('errors.requested_amount.0', 'This member already has a loan or an application in progress.');
    expect(LoanApplication::query()->count())->toBe(1);
});

test('a person sees only their own applications and can withdraw one that is still waiting', function () {
    $mine = LoanApplication::query()->findOrFail(applyAs($this, $this->plain, ($this->application)()));
    $theirs = LoanApplication::query()->findOrFail(applyAs($this, $this->friend, ($this->application)()));

    Sanctum::actingAs($this->plain);

    expect(array_column($this->getJson(($this->url)('me.loan-applications'))->assertOk()->json('data'), 'id'))->toBe([$mine->id]);

    $this->patchJson(($this->url)('me.loan-applications.cancel', [$theirs->id]))->assertNotFound();
    $this->patchJson(($this->url)('me.loan-applications.cancel', [$mine->id]))->assertOk()->assertJsonPath('message', 'The loan application has been cancelled.')->assertJsonPath('data.status', 'cancelled');
    $this->patchJson(($this->url)('me.loan-applications.cancel', [$mine->id]))->assertUnprocessable()->assertJsonPath('errors.application.0', 'This application can no longer be changed.');

    expect($theirs->refresh()->status)->toBe('submitted');
});

function applyAs($test, User $user, array $payload): int
{
    Sanctum::actingAs($user);

    return $test->postJson(($test->url)('me.loan-applications.store'), $payload)->assertCreated()->json('data.id');
}

test('the applicant names a guarantor, who is never themselves, a stranger or named twice', function () {
    $id = applyAs($this, $this->plain, ($this->application)());
    $outsider = addMemberTo(createGroupFor(User::factory()->create(), ['name' => 'Elsewhere']), User::factory()->create());
    $name = fn (int $memberId, int $amount = 50000) => $this->postJson(($this->url)('me.loan-applications.guarantors', [$id]), ['group_member_id' => $memberId, 'guaranteed_amount' => $amount]);

    $name($this->member->id)->assertUnprocessable()->assertJsonPath('errors.group_member_id.0', 'A member cannot guarantee their own loan.');
    $name($outsider->id)->assertUnprocessable()->assertJsonValidationErrors('group_member_id');
    $name($this->friendMember->id, 0)->assertUnprocessable()->assertJsonValidationErrors('guaranteed_amount');

    $name($this->friendMember->id)->assertCreated()->assertJsonPath('message', 'The guarantor has been added.')
        ->assertJsonPath('data.guarantors.0.name', $this->friend->name)->assertJsonPath('data.guarantors.0.status', 'pending')->assertJsonPath('data.guarantors.0.amount', '50000.00');
    $name($this->friendMember->id)->assertUnprocessable()->assertJsonValidationErrors('group_member_id');

    // Someone else's application cannot be given guarantors.
    Sanctum::actingAs($this->friend);
    $this->postJson(($this->url)('me.loan-applications.guarantors', [$id]), ['group_member_id' => $this->member->id, 'guaranteed_amount' => 1000])->assertNotFound();
});

test('a guarantor sees the requests made of them and accepts or declines each once', function () {
    $id = applyAs($this, $this->plain, ($this->application)());
    $this->postJson(($this->url)('me.loan-applications.guarantors', [$id]), ['group_member_id' => $this->friendMember->id, 'guaranteed_amount' => 50000])->assertCreated();
    $request = LoanGuarantor::query()->sole();

    // The borrower does not see the request, and cannot answer it for the guarantor.
    $this->getJson(($this->url)('me.guarantor-requests'))->assertOk()->assertJsonCount(0, 'data');
    $this->patchJson(($this->url)('me.guarantor-requests.respond', [$request->id]), ['decision' => 'accepted'])->assertNotFound();

    Sanctum::actingAs($this->friend);

    $this->getJson(($this->url)('me.guarantor-requests'))->assertOk()
        ->assertJsonPath('data.0.borrower.name', $this->plain->name)
        ->assertJsonPath('data.0.guaranteed_amount', '50000.00')
        ->assertJsonPath('data.0.loan_amount', '100000.00')
        ->assertJsonPath('data.0.can_respond', true);

    $this->patchJson(($this->url)('me.guarantor-requests.respond', [$request->id]), ['decision' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('decision');
    $this->patchJson(($this->url)('me.guarantor-requests.respond', [$request->id]), ['decision' => 'accepted', 'remarks' => 'Sawa'])
        ->assertOk()->assertJsonPath('message', 'You have accepted to guarantee this loan.')->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.can_respond', false);
    $this->patchJson(($this->url)('me.guarantor-requests.respond', [$request->id]), ['decision' => 'declined'])
        ->assertUnprocessable()->assertJsonPath('errors.decision.0', 'This guarantee can no longer be answered.');

    expect($request->refresh())->status->toBe('accepted')->remarks->toBe('Sawa')->responded_at->not->toBeNull();
});

test('a request for an application that was withdrawn can no longer be answered', function () {
    $id = applyAs($this, $this->plain, ($this->application)());
    $this->postJson(($this->url)('me.loan-applications.guarantors', [$id]), ['group_member_id' => $this->friendMember->id, 'guaranteed_amount' => 50000])->assertCreated();
    $this->patchJson(($this->url)('me.loan-applications.cancel', [$id]))->assertOk();

    Sanctum::actingAs($this->friend);

    $this->patchJson(($this->url)('me.guarantor-requests.respond', [LoanGuarantor::query()->value('id')]), ['decision' => 'accepted'])->assertUnprocessable();
    $this->getJson(($this->url)('me.guarantor-requests'))->assertJsonPath('data.0.can_respond', false);
});

test('members are found by number (or name) to be named as guarantors, without phone numbers and without the person themselves', function () {
    Sanctum::actingAs($this->plain);

    $found = $this->getJson(($this->url)('members.search').'?q='.urlencode($this->friendMember->member_number))->assertOk()->json('data');

    expect($found)->toBe([['id' => $this->friendMember->id, 'name' => $this->friend->name, 'member_number' => $this->friendMember->member_number]]);
    $this->getJson(($this->url)('members.search').'?q='.urlencode($this->member->member_number))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(($this->url)('members.search').'?q=a')->assertUnprocessable();
});

test('a person sees their own loans with the installment schedule and repayments, never another member\'s', function () {
    $mine = lendTo($this->member);
    $theirs = lendTo($this->friendMember, 50000);

    Sanctum::actingAs($this->plain);

    $list = $this->getJson(($this->url)('me.loans'))->assertOk()->json('data');

    expect(array_column($list, 'id'))->toBe([$mine->id])
        ->and($list[0])->toMatchArray(['principal' => '100000.00', 'total_payable' => '115000.00', 'paid' => '0.00', 'balance' => '115000.00', 'status' => 'active']);

    $this->getJson(($this->url)('me.loans.show', [$mine->id]))->assertOk()
        ->assertJsonCount(3, 'data.installments')
        ->assertJsonPath('data.installments.0.number', 1)
        ->assertJsonPath('data.installments.0.total_due', '38333.33')
        ->assertJsonPath('data.repayments', []);

    $this->getJson(($this->url)('me.loans.show', [$theirs->id]))->assertNotFound();
});
