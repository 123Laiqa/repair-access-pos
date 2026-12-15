<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\RaWhatsApp;
use Illuminate\Http\Request;

/** Meta calls this with delivery updates and customer replies. Every call is checked against the app secret. */
class RaWhatsAppWebhookController extends Controller
{
    public function verify(Request $r)
    {
        abort_unless(RaWhatsApp::available() && config('ra_whatsapp.provider') === 'meta', 404);
        $token = (string) config('ra_whatsapp.meta.verify_token');
        abort_unless(strlen($token) >= 16 && $r->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $r->query('hub_verify_token')), 403);
        return response((string) preg_replace('/\D/', '', (string) $r->query('hub_challenge')), 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $r)
    {
        abort_unless(RaWhatsApp::available() && config('ra_whatsapp.provider') === 'meta', 404);
        $secret = (string) config('ra_whatsapp.meta.app_secret');
        $sig = (string) $r->header('X-Hub-Signature-256');
        abort_unless(strlen($secret) >= 16 && str_starts_with($sig, 'sha256=')
            && hash_equals('sha256='.hash_hmac('sha256', $r->getContent(), $secret), $sig), 403);
        $payload = json_decode($r->getContent(), true);
        if (is_array($payload) && ($payload['object'] ?? null) === 'whatsapp_business_account') RaWhatsApp::handleWebhook($payload);
        return response()->json(['ok' => true]);
    }
}
