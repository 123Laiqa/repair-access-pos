<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class RaRoyalMailServices
{
    public function available(string $key): array
    {
        try {
            $response = Http::acceptJson()->withHeaders(['Authorization' => $key])
                ->withoutRedirecting()->connectTimeout(4)->timeout(10)
                ->get('https://api.parcel.royalmail.com/api/v1/services');
        } catch (ConnectionException) {
            $this->fail('Royal Mail could not be reached. Try again in a few minutes.');
        }
        if (!$response->ok()) {
            $this->fail(match ($response->status()) {
                401, 403 => 'Royal Mail refused this key. Check the Click & Drop API integration in your account.',
                429 => 'Royal Mail is handling too many requests. Wait a minute before retrying.',
                default => 'Royal Mail could not confirm the connection. Try again later.',
            });
        }
        // The provider returns a JSON array even when the account has no services.
        $groups = json_decode($response->body());
        if (!is_array($groups)) $this->fail('Royal Mail returned an unexpected service list. Try again later.');
        $services = [];
        foreach ($groups as $group) {
            if (!is_string($group->shippingAccountName ?? null) || !is_array($group->services ?? null)) {
                $this->fail('Royal Mail returned an incomplete shipping account. Try again later.');
            }
            foreach ($group->services as $service) {
                if (!is_string($service->serviceName ?? null) || !is_string($service->serviceCode ?? null)) {
                    $this->fail('Royal Mail returned incomplete service details. Try again later.');
                }
                $services[] = ['account' => $group->shippingAccountName, 'name' => $service->serviceName, 'code' => $service->serviceCode];
            }
        }
        return $services;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['connection' => $message]);
    }
}
