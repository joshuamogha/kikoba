<?php

namespace App\Support\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class KapuSmsGateway implements SmsGateway
{
    /**
     * @param  array{base_url: string, api_key: string, sender_id: string|null, timeout: int}  $config
     */
    public function __construct(private array $config) {}

    /**
     * A message that fails is never sent again here: after a timeout or a server error the message may still have been
     * queued, so repeating it could send it twice. Only a rate limit is waited out, because nothing was accepted then.
     */
    public function send(string $to, string $message): SmsResult
    {
        try {
            $response = $this->request()
                ->retry([1000, 3000], when: fn (\Throwable $e) => $e instanceof RequestException && $e->response->status() === 429, throw: false)
                ->post('/sms/send', array_filter(['to' => $to, 'message' => $message, 'sender_id' => $this->config['sender_id']]));
        } catch (ConnectionException $exception) {
            Log::error('Kapu SMS could not be reached: '.$exception->getMessage());

            return SmsResult::failed('CONNECTION', 'The SMS gateway could not be reached.');
        }

        if ($response->status() !== 202 && $response->status() !== 200) {
            return $this->failure($response);
        }

        $sms = $response->json('data.0') ?? [];

        return new SmsResult(true, $sms['message_id'] ?? null, $sms['status'] ?? 'queued');
    }

    public function status(string $messageId): ?SmsResult
    {
        try {
            $response = $this->request()->get("/sms/{$messageId}");
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->ok()) {
            return null;
        }

        $sms = $response->json('data') ?? $response->json();

        return new SmsResult(
            ! in_array($sms['status'] ?? null, ['failed'], true),
            $sms['message_id'] ?? $messageId,
            $sms['status'] ?? 'sent',
            $sms['failure_code'] ?? null,
            $sms['failure_reason'] ?? null,
        );
    }

    public function balance(): ?int
    {
        try {
            $response = $this->request()->get('/balance');
        } catch (ConnectionException) {
            return null;
        }

        return $response->ok() ? (int) $response->json('data.balance') : null;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->config['base_url'])
            ->withToken($this->config['api_key'])
            ->acceptJson()
            ->asJson()
            ->timeout($this->config['timeout']);
    }

    /**
     * Turn an error answer into a result. The full reason is logged; the key itself never is.
     */
    private function failure(Response $response): SmsResult
    {
        $status = $response->status();
        $reason = (string) ($response->json('message') ?? 'The SMS gateway refused the message.');

        Log::error("Kapu SMS answered {$status}: {$reason}");

        return SmsResult::failed(match (true) {
            $status === 401 || $status === 403 => 'CREDENTIALS',
            $status === 402 => 'BALANCE',
            $status === 422 => 'INVALID',
            $status === 429 => 'RATE_LIMIT',
            default => 'GATEWAY',
        }, $reason);
    }
}
