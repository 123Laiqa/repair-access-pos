<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Http;

/** Meta WhatsApp Cloud API. Business-started messages must use a template Meta has approved. */
final class MetaWhatsAppSender implements WhatsAppSender
{
    public function __construct(private array $c) {}

    public function ready(): bool
    {
        return preg_match('/^\d{6,20}$/', (string) ($this->c['phone_number_id'] ?? '')) === 1
            && strlen((string) ($this->c['access_token'] ?? '')) >= 20
            && preg_match('/^[a-z0-9_]{1,512}$/', (string) ($this->c['template'] ?? '')) === 1
            && preg_match('/^v\d{1,3}\.\d$/', (string) ($this->c['graph_version'] ?? '')) === 1;
    }

    public function sendTemplate(string $toE164, array $values): array
    {
        return $this->sendNamedTemplate($toE164, (string) ($this->c['template'] ?? ''), $values);
    }

    public function sendNamedTemplate(string $toE164, string $template, array $values): array
    {
        if (!$this->ready() || !preg_match('/^[a-z0-9_]{1,512}$/', $template)) return ['ok' => false, 'id' => null, 'error' => 'WhatsApp is not configured'];
        $res = Http::timeout(15)->withToken($this->c['access_token'])->acceptJson()->withOptions(['allow_redirects' => false])
            ->post('https://graph.facebook.com/'.$this->c['graph_version'].'/'.$this->c['phone_number_id'].'/messages', [
                'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => ltrim($toE164, '+'), 'type' => 'template',
                'template' => ['name' => $template, 'language' => ['code' => $this->c['language'] ?? 'en_GB'],
                    'components' => [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], array_values($values))]]],
            ]);
        $id = $res->json('messages.0.id');
        if ($res->successful() && is_string($id)) return ['ok' => true, 'id' => $id, 'error' => null];
        return ['ok' => false, 'id' => null, 'error' => mb_substr('WhatsApp '.$res->status().' '.$res->json('error.code').': '.(string) $res->json('error.message'), 0, 480)];
    }

    public function sendText(string $toE164, string $body): array
    {
        if (!$this->ready()) return ['ok' => false, 'id' => null, 'error' => 'WhatsApp is not configured'];
        $res = Http::timeout(15)->withToken($this->c['access_token'])->acceptJson()->withOptions(['allow_redirects' => false])
            ->post('https://graph.facebook.com/'.$this->c['graph_version'].'/'.$this->c['phone_number_id'].'/messages', [
                'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => ltrim($toE164, '+'), 'type' => 'text',
                'text' => ['preview_url' => false, 'body' => mb_substr($body, 0, 4096)],
            ]);
        $id = $res->json('messages.0.id');
        if ($res->successful() && is_string($id)) return ['ok' => true, 'id' => $id, 'error' => null];
        return ['ok' => false, 'id' => null, 'error' => mb_substr('WhatsApp '.$res->status().' '.$res->json('error.code').': '.(string) $res->json('error.message'), 0, 480)];
    }

    public function name(): string { return 'wa-meta'; }
}
