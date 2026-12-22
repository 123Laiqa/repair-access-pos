<?php

namespace App\Http\Controllers;

use App\Services\RaPlatformAccounts;
use App\Services\WhatsApp\RaWhatsApp;
use App\Services\WhatsApp\RaWhatsAppNumbers;
use Illuminate\Http\Request;

/** Meta calls this with delivery updates and customer replies. Every call is checked against the app secret. */
class RaWhatsAppWebhookController extends Controller
{
    /** The key may be on the server or, for the Tech Provider app, in Super Admin → Accounts → Meta. Short or missing keys never match. */
    private function matches(string $env, string $slot, callable $check): bool
    {
        foreach ([config('ra_whatsapp.meta.'.$env), RaPlatformAccounts::get('meta', $slot)] as $key) if (strlen((string) $key) >= 16 && $check((string) $key)) return true;
        return false;
    }

    public function verify(Request $r)
    {
        abort_unless((RaWhatsApp::available() || RaWhatsAppNumbers::enabled()) && config('ra_whatsapp.provider') === 'meta', 404);
        abort_unless($r->query('hub_mode') === 'subscribe' && $this->matches('verify_token', 'webhook_verify_token', fn ($t) => hash_equals($t, (string) $r->query('hub_verify_token'))), 403);
        return response((string) preg_replace('/\D/', '', (string) $r->query('hub_challenge')), 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $r)
    {
        abort_unless((RaWhatsApp::available() || RaWhatsAppNumbers::enabled()) && config('ra_whatsapp.provider') === 'meta', 404);
        $sig = (string) $r->header('X-Hub-Signature-256');
        abort_unless($this->matches('app_secret', 'app_secret', fn ($secret) => hash_equals('sha256='.hash_hmac('sha256', $r->getContent(), $secret), $sig)), 403);
        $payload = json_decode($r->getContent(), true);
        if (is_array($payload) && ($payload['object'] ?? null) === 'whatsapp_business_account') RaWhatsApp::handleWebhook($payload);
        return response()->json(['ok' => true]);
    }
}
