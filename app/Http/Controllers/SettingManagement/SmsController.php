<?php

namespace App\Http\Controllers\SettingManagement;

use App\Actions\SmsManagement\SendSms;
use App\Http\Controllers\Controller;
use App\Http\Requests\SettingManagement\SendTestSmsRequest;
use App\Models\SmsManagement\SmsMessage;
use App\Support\Sms\LogSmsGateway;
use App\Support\Sms\SmsGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SmsController extends Controller
{
    /**
     * The SMS gateway at a glance for platform admins: whether a key is set, the balance, what is waiting in the queue, the
     * latest messages and a form to send a real test message.
     */
    public function index(SmsGateway $gateway): View
    {
        $usesQueueTable = config('queue.default') === 'database' && Schema::hasTable('jobs');

        return view('backend.pages.setting-management.sms', [
            'live' => ! $gateway instanceof LogSmsGateway,
            'balance' => $gateway->balance(),
            'lowBalance' => (int) config('services.kapu_sms.low_balance'),
            'senderId' => config('services.kapu_sms.sender_id') ?: 'KAPU (default)',
            'queue' => config('queue.default'),
            'waiting' => $usesQueueTable ? DB::table('jobs')->count() : null,
            'failed' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
            'messages' => SmsMessage::query()->latest('id')->limit(20)->get(),
        ]);
    }

    /**
     * Send one real message straight through the gateway, not the queue, and say at once what the gateway answered. This tells a
     * gateway problem (key, balance, sender name) from a queue problem (no worker running).
     */
    public function test(SendTestSmsRequest $request, SendSms $sendSms, SmsGateway $gateway): RedirectResponse
    {
        $sms = $sendSms->handle($request->validated('phone_number'), $request->validated('message'), 'test', $request->user());

        if ($sms->status === SmsMessage::FAILED) {
            return back()->withInput()->with('error', "Not sent: {$sms->failure_code} - {$sms->failure_reason}");
        }

        return back()->with('status', $gateway instanceof LogSmsGateway
            ? 'No API key is set, so the message was only written to the log.'
            : "Accepted by the gateway for {$sms->recipient}: {$sms->provider_message_id} ({$sms->status}). Check the phone.");
    }

    /**
     * Ask the gateway what became of recent messages.
     */
    public function refresh(): RedirectResponse
    {
        Artisan::call('sms:refresh-status');

        return back()->with('status', trim(Artisan::output()) ?: 'Statuses refreshed.');
    }
}
