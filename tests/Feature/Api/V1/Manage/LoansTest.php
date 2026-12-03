<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanApplication;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-04-15');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair, ['name' => 'Umoja']);
    $this->treasurer = User::factory()->create();
    addMemberTo($this->group, $this->treasurer, ['Treasurer']);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->product = createLoanProductFor($this->group);
    $this->method = $this->group->paymentMethods()->value('id');
    $this->url = fn (string $name, array $parameters = []) => route("api.v1.groups.manage.{$name}", [$this->group->id, ...$parameters]);
    $this->apply = function (int $amount = 100000, array $overrides = []): LoanApplication {
        Sanctum::actingAs($this->plain);
        $id = $this->postJson(route('api.v1.groups.me.loan-applications.store', $this->group->id), ['loan_product_id' => $this->product->id, 'requested_amount' => $amount, 'duration_months' => 3, 'purpose' => 'Biashara', ...$overrides])->assertCreated()->json('data.id');

        return LoanApplication::query()->findOrFail($id);
    };
});

test('a leader sees every application, approves one for a smaller amount and the member is told', function () {
    $application = ($this->apply)();
    Sanctum::actingAs($this->treasurer);

    $this->getJson(($this->url)('loan-applications').'?status=submitted')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_approve', true);
    $this->getJson(($this->url)('pending'))->assertJsonPath('data.loan_applications', 1);

    $this->patchJson(($this->url)('loan-applications.approve', [$application->id]), ['approved_amount' => 200000])->assertUnprocessable()->assertJsonValidationErrors('approved_amount');
    $this->patchJson(($this->url)('loan-applications.approve', [$application->id]), ['approved_amount' => 80000])
        ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.approved_amount', '80000.00')->assertJsonPath('data.can_disburse', true);
    $this->patchJson(($this->url)('loan-applications.approve', [$application->id]), ['approved_amount' => 80000])->assertUnprocessable()->assertJsonPath('errors.record.0', 'Only a submitted application can be approved.');

    expect($this->plain->notifications()->count())->toBe(1);
});

test('an application that still lacks its guarantors cannot be approved, and a rejection needs a reason', function () {
    $this->product->update(['guarantors_required' => 1]);
    $application = ($this->apply)();
    Sanctum::actingAs($this->chair);

    $this->patchJson(($this->url)('loan-applications.approve', [$application->id]), ['approved_amount' => 100000])
        ->assertUnprocessable()->assertJsonPath('errors.record.0', 'This product needs 1 accepted guarantor(s) before approval.');

    $this->patchJson(($this->url)('loan-applications.reject', [$application->id]), [])->assertUnprocessable()->assertJsonValidationErrors('rejection_reason');
    $this->patchJson(($this->url)('loan-applications.reject', [$application->id]), ['rejection_reason' => 'Too many loans'])
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'Too many loans');
});

test('an approved application is disbursed once, into a loan with its schedule', function () {
    $application = ($this->apply)();
    Sanctum::actingAs($this->chair);
    $this->patchJson(($this->url)('loan-applications.approve', [$application->id]), ['approved_amount' => 100000])->assertOk();

    $this->postJson(($this->url)('loans.store'), ['loan_application_id' => $application->id, 'disbursement_date' => '2026-04-15'])
        ->assertCreated()->assertJsonPath('data.principal', '100000.00')->assertJsonPath('data.total_payable', '115000.00')->assertJsonPath('data.status', 'active');
    $this->postJson(($this->url)('loans.store'), ['loan_application_id' => $application->id, 'disbursement_date' => '2026-04-15'])->assertUnprocessable()->assertJsonValidationErrors('loan_application_id');

    $loan = Loan::query()->sole();
    $this->getJson(($this->url)('loans.show', [$loan->id]))->assertOk()->assertJsonCount(3, 'data.installments')->assertJsonPath('data.installments.0.total_due', '38333.33');
    $this->getJson(($this->url)('loans').'?status=active&q='.urlencode($this->member->member_number))->assertOk()->assertJsonCount(1, 'data');
});

test('a loan that already happened is recorded in one step', function () {
    Sanctum::actingAs($this->chair);

    $this->postJson(($this->url)('loan-applications.record'), [
        'group_member_id' => $this->member->id, 'loan_product_id' => $this->product->id, 'requested_amount' => 50000, 'duration_months' => 3,
        'purpose' => 'Old loan', 'application_date' => '2026-03-01', 'disbursement_date' => '2026-03-01',
    ])->assertCreated()->assertJsonStructure(['data' => ['application_id', 'loan_id', 'loan_number']]);

    expect(Loan::query()->count())->toBe(1);
});

test('a repayment is recorded, approved against the loan, and cannot be approved twice or exceed the balance', function () {
    $loan = app(RecordExistingLoan::class)->handle(
        $this->group, $this->product, $this->chair,
        ['group_member_id' => $this->member->id, 'requested_amount' => 100000, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse('2026-03-01'), Carbon::parse('2026-03-01'),
    )[1];
    Sanctum::actingAs($this->treasurer);

    $this->postJson(($this->url)('repayments.store'), ['loan_id' => $loan->id, 'payment_method_id' => $this->method, 'payment_date' => '2026-04-10', 'amount' => 999999])->assertUnprocessable()->assertJsonValidationErrors('amount');

    $id = $this->postJson(($this->url)('repayments.store'), ['loan_id' => $loan->id, 'payment_method_id' => $this->method, 'payment_date' => '2026-04-10', 'amount' => 38333.33])
        ->assertCreated()->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.amount', '38333.33')->json('data.0.id');
    $this->getJson(($this->url)('pending'))->assertJsonPath('data.repayments', 1);

    $this->patchJson(($this->url)('repayments.approve', [$id]))->assertOk()->assertJsonPath('data.status', 'approved');
    $this->patchJson(($this->url)('repayments.approve', [$id]))->assertUnprocessable()->assertJsonPath('errors.record.0', 'Only a pending repayment can be approved.');

    expect($loan->refresh()->outstanding_balance)->toEqual(76666.67);

    $this->putJson(($this->url)('repayments.update', [$id]), ['payment_method_id' => $this->method, 'payment_date' => '2026-04-10', 'amount' => 20000])->assertOk()->assertJsonPath('data.amount', '20000.00');
    expect($loan->refresh()->outstanding_balance)->toEqual(95000.0);

    $this->deleteJson(($this->url)('repayments.destroy', [$id]))->assertOk();
    expect($loan->refresh()->outstanding_balance)->toEqual(115000.0)->and(LoanRepayment::query()->count())->toBe(0);
});

test('a plain member is refused the loan decisions, and a loan of another group is not found', function () {
    $application = ($this->apply)();
    $other = createGroupFor($chair = User::factory()->create(), ['name' => 'Elsewhere']);
    $otherLoan = app(RecordExistingLoan::class)->handle(
        $other, createLoanProductFor($other), $chair,
        ['group_member_id' => $other->groupMembers()->value('id'), 'requested_amount' => 50000, 'duration_months' => 3, 'purpose' => 'x'],
        Carbon::parse('2026-03-01'), Carbon::parse('2026-03-01'),
    )[1];

    Sanctum::actingAs($this->plain);
    $this->patchJson(($this->url)('loan-applications.approve', [$application->id]), ['approved_amount' => 1000])->assertForbidden();

    Sanctum::actingAs($this->chair);
    $this->getJson(($this->url)('loans.show', [$otherLoan->id]))->assertNotFound();
});
