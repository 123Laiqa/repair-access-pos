<?php

namespace App\Http\Controllers;

use App\Services\RaRoyalMailServices;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaRoyalMailSettingsController extends RaOperationsController
{
    public function show(Request $request)
    {
        $shop = $this->member($request, ['owner']);
        $connection = DB::table('ra_royal_mail_connections')->where('ra_shop_id', $shop)->first(['services', 'last_verified_at']);
        $services = $connection ? json_decode($connection->services, true, 512, JSON_THROW_ON_ERROR) : [];
        return response()->view('ra.operations.royal_mail_settings', compact('connection', 'services'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request, RaRoyalMailServices $client)
    {
        $shop = $this->member($request, ['owner']);
        // Use Laravel's never-flashed password field for all error paths.
        $key = $request->input('password');
        if (!is_string($key) || !preg_match('/^[!-~]{8,500}$/D', $key)) {
            throw ValidationException::withMessages(['connection' => 'Enter the complete Click & Drop integration key without spaces.']);
        }
        $services = $client->available($key);
        DB::table('ra_royal_mail_connections')->upsert([[
            'ra_shop_id' => $shop, 'encrypted_key' => Crypt::encryptString($key),
            'services' => json_encode($services, JSON_THROW_ON_ERROR), 'last_verified_at' => now(),
        ]], ['ra_shop_id'], ['encrypted_key', 'services', 'last_verified_at']);
        return to_route('ra.royal-mail.settings')->with('message', 'Royal Mail connection verified.');
    }

    public function refresh(Request $request, RaRoyalMailServices $client)
    {
        $shop = $this->member($request, ['owner']);
        $query = DB::table('ra_royal_mail_connections')->where('ra_shop_id', $shop);
        $connection = $query->first();
        abort_unless($connection, 409, 'Connect your Royal Mail account first.');
        try {
            $key = Crypt::decryptString($connection->encrypted_key);
        } catch (DecryptException) {
            throw ValidationException::withMessages(['connection' => 'Please reconnect with your current integration key.']);
        }
        $services = $client->available($key);
        // A delayed response for an old key must never overwrite a newly connected account.
        $query->where('encrypted_key', $connection->encrypted_key)
            ->update(['services' => json_encode($services, JSON_THROW_ON_ERROR), 'last_verified_at' => now()]);
        return to_route('ra.royal-mail.settings')->with('message', 'Connection check finished.');
    }

    public function disconnect(Request $request)
    {
        $shop = $this->member($request, ['owner']);
        DB::table('ra_royal_mail_connections')->where('ra_shop_id', $shop)->delete();
        return to_route('ra.royal-mail.settings')->with('message', 'Royal Mail disconnected from this shop.');
    }
}
