<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;

/** Twilio Programmable Messaging. Needs an account SID, auth token and a messaging service SID. */
final class TwilioSmsProvider implements SmsProvider
{
    public function __construct(private array $config) {}

    public function ready(): bool
    {
        return preg_match('/^AC[0-9a-f]{32}$/', (string) ($this->config['account_sid'] ?? '')) === 1
            && strlen((string) ($this->config['auth_token'] ?? '')) >= 16
            && preg_match('/^MG[0-9a-f]{32}$/', (string) ($this->config['messaging_service_sid'] ?? '')) === 1;
    }

    public function send(string $to, string $body, string $from): array
    {
        if (!$this->ready()) return ['ok' => false, 'id' => null, 'error' => 'Twilio is not configured'];
        $sid = $this->config['account_sid'];
        $response = Http::asForm()->timeout(15)->withBasicAuth($sid, $this->config['auth_token'])
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                'To' => $to, 'Body' => $body, 'MessagingServiceSid' => $this->config['messaging_service_sid'],
            ]);
        if ($response->successful() && is_string($response->json('sid'))) {
            return ['ok' => true, 'id' => $response->json('sid'), 'error' => null];
        }
        return ['ok' => false, 'id' => null, 'error' => mb_substr('Twilio '.$response->status().': '.(string) $response->json('message'), 0, 480)];
    }

    public function name(): string { return 'twilio'; }
}
