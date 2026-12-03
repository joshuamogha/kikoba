<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Models\NotificationManagement\DeviceToken;
use App\Models\PaymentManagement\Contribution;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use App\Notifications\MemberAlert;
use App\Support\Push\PushGateway;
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
    $this->fund = createFundFor($this->group);
    $this->product = createLoanProductFor($this->group);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
});

/**
 * A phone that records what it is sent.
 */
function recordingPush(): object
{
    $gateway = new class implements PushGateway
    {
        /** @var array<int, array{tokens: array<int, string>, title: string, body: string, data: array<string, string>}> */
        public array $sent = [];

        public function send(array $tokens, string $title, string $body, array $data = []): void
        {
            $this->sent[] = compact('tokens', 'title', 'body', 'data');
        }
    };
    app()->instance(PushGateway::class, $gateway);

    return $gateway;
}

function alertFor(User $user, string $type = 'contribution_approved'): void
{
    $user->notify((new MemberAlert($type, ['amount' => 'TZS 1,000', 'group' => 'Umoja'], ['group_id' => 1]))->locale('en'));
}

test('the inbox lists the person\'s own notifications, newest first, with the number not read yet', function () {
    alertFor($this->plain);
    $this->travel(1)->minute();
    alertFor($this->plain, 'contribution_approved');
    alertFor($this->friend);

    Sanctum::actingAs($this->plain);

    $response = $this->getJson(route('api.v1.notifications.index'))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('unread_count', 2);

    expect($response->json('data.0'))->toMatchArray(['type' => 'contribution_approved', 'title' => 'Contribution approved', 'read' => false])
        ->and($response->json('data.0.body'))->toBe('Your contribution of TZS 1,000 in Umoja has been approved.')
        ->and($response->json('data.0.target'))->toBe(['group_id' => 1]);
});

test('a notification can be marked read, only by its owner, and all can be read at once', function () {
    alertFor($this->plain);
    alertFor($this->plain);
    alertFor($this->friend);
    [$first, $second] = $this->plain->notifications()->pluck('id')->all();
    $theirs = $this->friend->notifications()->value('id');

    Sanctum::actingAs($this->plain);

    $this->patchJson(route('api.v1.notifications.read', $theirs))->assertNotFound();
    $this->patchJson(route('api.v1.notifications.read', $first))->assertOk()->assertJsonPath('data.read', true);
    $this->getJson(route('api.v1.notifications.index', ['unread' => 1]))->assertJsonCount(1, 'data')->assertJsonPath('unread_count', 1);

    $this->postJson(route('api.v1.notifications.read-all'))->assertOk()->assertJsonPath('unread_count', 0);

    expect($this->plain->unreadNotifications()->count())->toBe(0)->and($this->friend->unreadNotifications()->count())->toBe(1);
});

test('a phone is registered for push, handed over when another person registers it, and can be removed', function () {
    Sanctum::actingAs($this->plain);

    $this->postJson(route('api.v1.me.devices.store'), ['token' => 'abc', 'platform' => 'android', 'device_name' => 'Pixel 8'])
        ->assertCreated()->assertJsonPath('message', 'This phone is registered to receive notifications.');
    $this->postJson(route('api.v1.me.devices.store'), ['token' => 'abc', 'platform' => 'android'])->assertCreated();
    $this->postJson(route('api.v1.me.devices.store'), ['token' => 'abc', 'platform' => 'windows'])->assertUnprocessable()->assertJsonValidationErrors('platform');

    expect(DeviceToken::query()->count())->toBe(1)->and($this->plain->deviceTokens()->count())->toBe(1);

    Sanctum::actingAs($this->friend);
    $this->postJson(route('api.v1.me.devices.store'), ['token' => 'abc', 'platform' => 'ios'])->assertCreated();

    expect(DeviceToken::query()->sole())->user_id->toBe($this->friend->id)->platform->toBe('ios');

    Sanctum::actingAs($this->plain);
    $this->deleteJson(route('api.v1.me.devices.destroy'), ['token' => 'abc'])->assertOk();
    expect(DeviceToken::query()->count())->toBe(1);

    Sanctum::actingAs($this->friend);
    $this->deleteJson(route('api.v1.me.devices.destroy'), ['token' => 'abc'])->assertOk();
    expect(DeviceToken::query()->count())->toBe(0);
});

test('approving a contribution tells that member in English, and sends a push to their phones', function () {
    $push = recordingPush();
    DeviceToken::factory()->create(['user_id' => $this->plain->id, 'token' => 'plain-phone']);
    DeviceToken::factory()->create(['user_id' => $this->friend->id, 'token' => 'friend-phone']);

    payFor($this, $this->member, '2026-04', 20000, '2026-04-10');

    $entry = $this->plain->notifications()->sole();

    expect($entry->data)->toMatchArray(['type' => 'contribution_approved', 'title' => 'Contribution approved'])
        ->and($entry->data['body'])->toContain('20,000')->toContain('Umoja')
        ->and($entry->data['data'])->toHaveKey('contribution_id')->and($entry->data['data']['group_id'])->toBe($this->group->id)
        ->and($this->friend->notifications()->count())->toBe(0)
        ->and($this->chair->notifications()->count())->toBe(0)
        ->and($push->sent)->toHaveCount(1)
        ->and($push->sent[0]['tokens'])->toBe(['plain-phone'])
        ->and($push->sent[0]['title'])->toBe('Contribution approved');
});

test('a member with no account, or a person without a phone registered, gets no push', function () {
    $push = recordingPush();
    $noAccount = $this->group->groupMembers()->forceCreate([
        'name' => 'Bila Akaunti', 'phone_number' => '255799000111', 'membership_type_id' => $this->member->membership_type_id, 'member_number' => 'M-901',
        'joined_at' => today(), 'membership_status' => 'active', 'user_id' => null,
    ]);

    payFor($this, $noAccount, '2026-04', 5000, '2026-04-10');
    payFor($this, $this->member, '2026-04', 6000, '2026-04-11');

    expect($this->plain->notifications()->count())->toBe(1)->and($push->sent)->toBe([]);
});

test('a problem with the push service never stops what was being recorded', function () {
    app()->instance(PushGateway::class, new class implements PushGateway
    {
        public function send(array $tokens, string $title, string $body, array $data = []): void
        {
            throw new RuntimeException('Push service is down');
        }
    });
    DeviceToken::factory()->create(['user_id' => $this->plain->id]);

    $id = payFor($this, $this->member, '2026-04', 20000, '2026-04-10');

    expect(Contribution::query()->findOrFail($id)->status)->toBe('approved');
});

test('a loan decision tells the borrower, and a guarantor request tells the guarantor', function () {
    $apply = fn () => $this->actingAs($this->plain)->postJson(route('loan-applications.store'), [
        'group_id' => $this->group->id, 'group_member_id' => $this->member->id, 'loan_product_id' => $this->product->id,
        'requested_amount' => 100000, 'duration_months' => 3, 'purpose' => 'Biashara',
    ])->assertCreated()->json('data.id');

    $rejected = $apply();
    $this->actingAs($this->chair)->patchJson(route('loan-applications.reject', $rejected), ['rejection_reason' => 'Hakuna fedha'])->assertOk();

    expect($this->plain->notifications()->sole()->data['title'])->toBe('Loan application rejected');

    $this->plain->notifications()->delete();
    $approved = $apply();
    $this->actingAs($this->chair)->patchJson(route('loan-applications.approve', $approved), ['approved_amount' => 90000])->assertOk();

    $entry = $this->plain->notifications()->sole();
    expect($entry->data)->toMatchArray(['type' => 'loan_approved', 'title' => 'Loan application approved'])
        ->and($entry->data['body'])->toContain('90,000')->toContain('Umoja')
        ->and($entry->data['data']['loan_application_id'])->toBe($approved);

    $this->plain->notifications()->delete();
    Sanctum::actingAs($this->friend);
    $open = $this->postJson(route('api.v1.groups.me.loan-applications.store', $this->group->id), ['loan_product_id' => $this->product->id, 'requested_amount' => 50000, 'duration_months' => 3, 'purpose' => 'Ada'])->assertCreated()->json('data.id');
    $this->postJson(route('api.v1.groups.me.loan-applications.guarantors', [$this->group->id, $open]), ['group_member_id' => $this->member->id, 'guaranteed_amount' => 25000])->assertCreated();

    $request = $this->plain->notifications()->sole();
    expect($request->data)->toMatchArray(['type' => 'guarantor_requested', 'title' => 'Guarantee request'])
        ->and($request->data['body'])->toBe("{$this->friend->name} is asking you to guarantee a loan of TZS 25,000 in Umoja.");
});

test('every member with an account is told what they receive when a share-out is posted', function () {
    $shareOut = ShareOut::factory()->posted()->create(['group_id' => $this->group->id, 'financial_cycle_id' => $this->cycle->id]);
    MemberShareOut::factory()->create(['share_out_id' => $shareOut->id, 'group_member_id' => $this->member->id, 'payout_amount' => 150000]);
    MemberShareOut::factory()->create(['share_out_id' => $shareOut->id, 'group_member_id' => $this->friendMember->id, 'payout_amount' => 40000]);

    app(SendMemberAlerts::class)->shareOutPosted($shareOut);

    expect($this->plain->notifications()->sole()->data)->toMatchArray(['type' => 'share_out_posted', 'title' => 'Share-out announced'])
        ->and($this->plain->notifications()->sole()->data['body'])->toContain('TZS 150,000')->toContain($this->cycle->name)
        ->and($this->friend->notifications()->sole()->data['body'])->toContain('TZS 40,000');
});

test('installments are reminded three days before and on the day, and never once paid', function () {
    $loan = app(RecordExistingLoan::class)->handle(
        $this->group, $this->product, $this->chair,
        ['group_member_id' => $this->member->id, 'requested_amount' => 100000, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse('2026-04-15'), Carbon::parse('2026-04-15'),
    )[1];
    $due = $loan->loanInstallments()->orderBy('installment_number')->first()->due_date;

    $this->travelTo($due->copy()->subDays(3));
    $this->artisan('loans:notify-due')->assertSuccessful();

    $reminder = $this->plain->notifications()->sole();
    expect($reminder->data)->toMatchArray(['type' => 'installment_due', 'title' => 'Loan payment reminder'])
        ->and($reminder->data['body'])->toContain('TZS 38,333')->toContain($due->toDateString());

    $this->travelTo($due);
    $this->artisan('loans:notify-due')->assertSuccessful();

    expect($this->plain->notifications()->count())->toBe(2)
        ->and($this->plain->notifications()->latest('created_at')->get()->pluck('data.type')->sort()->values()->all())->toBe(['installment_due', 'installment_due_today']);

    $loan->loanInstallments()->update(['status' => 'paid']);
    $this->artisan('loans:notify-due')->assertSuccessful();

    expect($this->plain->notifications()->count())->toBe(2);
});

test('the notification endpoints need a verified phone', function () {
    Sanctum::actingAs(User::factory()->unverifiedPhone()->create());

    $this->getJson(route('api.v1.notifications.index'))->assertForbidden()->assertJsonPath('code', 'phone_not_verified');
});
