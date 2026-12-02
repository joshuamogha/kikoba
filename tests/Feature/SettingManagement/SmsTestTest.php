<?php

use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\User;
use App\Support\Sms\SmsResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('the command sends one real message straight through the gateway and records it', function () {
    $sms = fakeSms();

    $this->artisan('sms:test', ['phone' => '+255 712 345 678', '--message' => 'Hello test'])
        ->expectsOutputToContain('Accepted by the gateway for 255712345678')->assertSuccessful();

    expect($sms->sent)->toBe([['to' => '255712345678', 'message' => 'Hello test']])
        ->and(SmsMessage::query()->sole())->purpose->toBe('test')->provider_message_id->toBe('SMS-TEST-1');
});

test('the command refuses a number that is not a Tanzanian mobile, and reports a gateway failure', function () {
    $sms = fakeSms();

    $this->artisan('sms:test', ['phone' => '0222110000'])->expectsOutputToContain('not a Tanzanian mobile number')->assertFailed();
    expect($sms->sent)->toBe([]);

    $sms->answer = SmsResult::failed('BALANCE', 'Not enough SMS balance');
    $this->artisan('sms:test', ['phone' => '0712345678'])->expectsOutputToContain('Not sent: BALANCE - Not enough SMS balance')->assertFailed();
});

test('the command warns when no key is set because nothing is really sent', function () {
    config(['services.kapu_sms.api_key' => null]);

    $this->artisan('sms:test', ['phone' => '0712345678'])->expectsOutputToContain('KAPU_SMS_API_KEY is not set')->assertSuccessful();
});

test('only platform admins can open the SMS page, send a test or refresh statuses', function () {
    $user = User::factory()->create();

    $this->get(route('sms.index'))->assertRedirect(route('login'));
    $this->actingAs($user)->get(route('sms.index'))->assertForbidden();
    $this->post(route('sms.test'), ['phone_number' => '0712345678', 'message' => 'x'])->assertForbidden();
    $this->post(route('sms.refresh'))->assertForbidden();

    expect(SmsMessage::query()->count())->toBe(0);
});

test('the page shows the gateway, the balance, the queue and the latest messages', function () {
    fakeSms();
    config(['queue.default' => 'database']);
    SmsMessage::factory()->create(['recipient' => '255712345678', 'provider_message_id' => null, 'purpose' => 'phone_verification']);
    SmsMessage::factory()->create(['recipient' => '255765000111', 'status' => 'failed', 'failure_code' => 'BALANCE', 'failure_reason' => 'No credit', 'provider_message_id' => null]);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp]);

    $page = $this->actingAs(User::factory()->platformAdmin()->create())->get(route('sms.index'))->assertOk();

    $page->assertSee('Send a test message')->assertSee('500')->assertSee('255712345678')->assertSee('not sent yet')->assertSee('BALANCE: No credit')
        ->assertSee('the queue worker may not be running');
});

test('a platform admin sends a test and sees what the gateway answered', function () {
    $sms = fakeSms();
    $admin = User::factory()->platformAdmin()->create();

    $this->actingAs($admin)->post(route('sms.test'), ['phone_number' => '0712 345 678', 'message' => 'Hello from the admin'])
        ->assertRedirect()->assertSessionHas('status');

    expect($sms->sent)->toBe([['to' => '255712345678', 'message' => 'Hello from the admin']])
        ->and(SmsMessage::query()->sole())->purpose->toBe('test')->user_id->toBe($admin->id);

    $this->get(route('sms.index'))->assertSee('SMS-TEST-1');
});

test('a failed test shows the gateway reason to the admin', function () {
    $sms = fakeSms();
    $sms->answer = SmsResult::failed('CREDENTIALS', 'Invalid API key');

    $this->actingAs(User::factory()->platformAdmin()->create())->post(route('sms.test'), ['phone_number' => '0712345678', 'message' => 'x'])
        ->assertSessionHas('error', 'Not sent: CREDENTIALS - Invalid API key');
});

test('a test needs a Tanzanian mobile number and a message of one SMS', function (array $data, string $field) {
    $sms = fakeSms();

    $this->actingAs(User::factory()->platformAdmin()->create())->post(route('sms.test'), $data)->assertSessionHasErrors($field);

    expect($sms->sent)->toBe([]);
})->with([
    'a landline' => [['phone_number' => '0222110000', 'message' => 'x'], 'phone_number'],
    'letters' => [['phone_number' => 'abc', 'message' => 'x'], 'phone_number'],
    'no message' => [['phone_number' => '0712345678', 'message' => ''], 'message'],
    'a long message' => [['phone_number' => '0712345678', 'message' => str_repeat('a', 161)], 'message'],
]);

test('the page is in the platform admin menu', function () {
    $this->actingAs(User::factory()->platformAdmin()->create())->get(route('users.index'))->assertSee(route('sms.index'), false);
});
