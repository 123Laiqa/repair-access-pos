<?php

namespace App\Services;

use App\Models\PosInstallation;
use Illuminate\Support\Facades\Http;

/** Signed calls to the POS for Eva's training page. Nothing is stored in the CRM. */
final class EvaTraining
{
    public static function installation(): ?PosInstallation
    {
        return PosInstallation::where('active', true)->whereNotNull('base_url')->where('base_url', '!=', '')->orderBy('id')->first();
    }

    /** @return array{status: int, body: array} status 0: the POS did not answer */
    public static function call(string $method, string $path = '', array $data = []): array
    {
        $inst = self::installation();
        if (!$inst) return ['status' => 0, 'body' => []];
        $path = '/api/v1/eva-training'.$path;
        $body = $method === 'GET' ? '' : json_encode($data);
        $ts = (string) time();
        $sign = hash_hmac('sha256', "$ts\n$method\n$path\n".hash('sha256', $body), $inst->shared_secret);
        try {
            $req = Http::connectTimeout(5)->timeout(25)->withoutRedirecting()
                ->withHeaders(['X-RA-Installation' => $inst->key, 'X-RA-Timestamp' => $ts, 'X-RA-Signature' => $sign, 'Accept' => 'application/json']);
            $url = rtrim($inst->base_url, '/').$path;
            $res = $method === 'GET' ? $req->get($url) : $req->withBody($body, 'application/json')->post($url);
            return ['status' => $res->status(), 'body' => (array) $res->json()];
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return ['status' => 0, 'body' => []];
        }
    }
}
