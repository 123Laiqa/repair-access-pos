<?php

namespace App\Services;

use App\Models\PosInstallation;
use Illuminate\Http\Client\{ConnectionException, Response};
use Illuminate\Support\Facades\Http;

/** Signed calls to the POS for the Bank payments page. The payments and screenshots stay in the POS; nothing is stored in the CRM. */
final class BankPayments
{
    /** Null: the POS did not answer. */
    public static function call(string $method, string $path = '', array $data = []): ?Response
    {
        $inst = PosInstallation::where('active', true)->whereNotNull('base_url')->where('base_url', '!=', '')->orderBy('id')->first();
        if (!$inst) return null;
        $path = '/api/v1/bank-payments'.$path;
        $body = $method === 'GET' ? '' : json_encode($data);
        $ts = (string) time();
        $sign = hash_hmac('sha256', "$ts\n$method\n$path\n".hash('sha256', $body), $inst->shared_secret);
        $req = Http::connectTimeout(5)->timeout(20)->withoutRedirecting()
            ->withHeaders(['X-RA-Installation' => $inst->key, 'X-RA-Timestamp' => $ts, 'X-RA-Signature' => $sign, 'Accept' => 'application/json']);
        $url = rtrim($inst->base_url, '/').$path;
        try {
            return $method === 'GET' ? $req->get($url) : $req->withBody($body, 'application/json')->post($url);
        } catch (ConnectionException) {
            return null;
        }
    }
}
