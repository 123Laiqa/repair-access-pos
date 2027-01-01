<?php

namespace App\Http\Controllers;

use App\Services\RaCrmSuperAdmin;
use Illuminate\Http\Request;

final class RaCrmSuperAdminController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Frame-Options' => 'DENY'];

    private const CODE_HEADERS = self::HEADERS + ['Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'"];

    public function issue(Request $r, RaCrmSuperAdmin $service)
    {
        return response()->json($service->issue($r), 201, self::HEADERS);
    }

    public function enter(Request $r)
    {
        RaCrmSuperAdmin::authenticatedOwner($r);
        return response()->view('ra.crm-super-admin.enter', [], 200, self::CODE_HEADERS);
    }

    public function consume(Request $r, RaCrmSuperAdmin $service)
    {
        return redirect()->away($service->consume($r), 303, self::HEADERS);
    }
}
