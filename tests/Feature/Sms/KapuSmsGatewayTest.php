<?php

use App\Actions\SmsManagement\SendSms;
use App\Models\SmsManagement\SmsMessage;
use App\Support\Sms\KapuSmsGateway;
use App\Support\Sms\LogSmsGateway;
use App\Support\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function kapu(array $config = []): KapuSmsGateway
{
    return new KapuSmsGateway([
        'base_url' => 'https://sms.kapu.co.tz/api/v1', 'api_key' => 'sk_test_key', 'sender_id' => null, 'timeout' => 5, ...$config,
    ]);
}

test('a message is posted with the key as a bearer token and the queued result is returned', function () {
    Http::fake(['sms.kapu.co.tz/api/v1/sms/send' => Http::response([
        'message' => 'Message queued.', 'sms_used' => 1,
        'data' => [['message_id' => 'SMS-20260929-K3M9Q2XA7B', 'recipient' => '255745520855', 'status' => 'queued']],
    ], 202)]);

    $result = kapu(['sender_id' => 'KIBUBU'])->send('255745520855', 'Hello');

    expect($result)->accepted->toBeTrue()->messageId->toBe('SMS-20260929-K3M9Q2XA7B')->status->toBe('queued');

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer sk_test_key')
        && $request->hasHeader('Accept', 'application/json')
        && $request->data() === ['to' => '255745520855', 'message' => 'Hello', 'sender_id' => 'KIBUBU']);
});

test('no sender name is sent when none is set', function () {
    Http::fake(['*' => Http::response(['data' => [['message_id' => 'SMS-1', 'status' => 'queued']]], 202)]);

    kapu()->send('255745520855', 'Hello');

    Http::assertSent(fn (Request $request) => ! array_key_exists('sender_id', $request->data()));
});

test('errors become a failed result without the message being sent again', function (int $status, string $code) {
    Http::fake(['*' => Http::response(['message' => 'Nope.'], $status)]);

    $result = kapu()->send('255745520855', 'Hello');

    expect($result)->accepted->toBeFalse()->failureCode->toBe($code);
    Http::assertSentCount($status === 429 ? 3 : 1);
})->with([
    'wrong key' => [401, 'CREDENTIALS'],
    'suspended' => [403, 'CREDENTIALS'],
    'no balance' => [402, 'BALANCE'],
    'bad number' => [422, 'INVALID'],
    'server error' => [500, 'GATEWAY'],
    'rate limited, waited out twice' => [429, 'RATE_LIMIT'],
]);

test('an unreachable gateway is a failure, not an exception, and is not tried again', function () {
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        throw new ConnectionException('timed out');
    });

    expect(kapu()->send('255745520855', 'Hello'))->accepted->toBeFalse()->failureCode->toBe('CONNECTION')
        ->and($attempts)->toBe(1);
});

test('the balance and the status of a message can be read', function () {
    Http::fake([
        '*/balance' => Http::response(['data' => ['balance' => 4820, 'unit' => 'sms']]),
        '*/sms/SMS-1' => Http::response(['data' => ['message_id' => 'SMS-1', 'status' => 'failed', 'failure_code' => 'UNDELIV', 'failure_reason' => 'The phone was switched off.']]),
    ]);

    expect(kapu()->balance())->toBe(4820)
        ->and(kapu()->status('SMS-1'))->accepted->toBeFalse()->failureCode->toBe('UNDELIV');
});

test('without an API key messages are only logged', function () {
    config(['services.kapu_sms.api_key' => null]);
    expect(app(SmsGateway::class))->toBeInstanceOf(LogSmsGateway::class);

    config(['services.kapu_sms.api_key' => 'sk_live']);
    expect(app(SmsGateway::class))->toBeInstanceOf(KapuSmsGateway::class);
});

test('every message is recorded, a code is masked and a number that cannot receive SMS is not sent', function () {
    $gateway = fakeSms();

    $sent = app(SendSms::class)->handle('255712345678', 'Code: 123456', 'phone_verification', logged: 'Code: ******');
    $refused = app(SendSms::class)->handle('254712345678', 'Hello', 'test');

    expect($sent)->status->toBe('queued')->message->toBe('Code: ******')->provider_message_id->toBe('SMS-TEST-1')
        ->and($refused)->status->toBe(SmsMessage::FAILED)->failure_code->toBe('INVALID')
        ->and($gateway->sent)->toHaveCount(1);
});

test('the balance and status commands read the gateway', function () {
    fakeSms();
    $pending = SmsMessage::factory()->create();

    $this->artisan('sms:balance')->assertSuccessful();
    $this->artisan('sms:refresh-status')->assertSuccessful();

    expect($pending->refresh()->status)->toBe(SmsMessage::QUEUED);
});
