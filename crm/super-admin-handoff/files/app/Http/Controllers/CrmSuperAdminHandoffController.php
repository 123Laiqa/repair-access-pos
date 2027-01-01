<?php

namespace App\Http\Controllers;

use App\Services\CrmSuperAdminHandoff;
use Illuminate\Http\Request;

final class CrmSuperAdminHandoffController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Frame-Options' => 'DENY'];

    public function index(Request $r)
    {
        abort_unless(CrmSuperAdminHandoff::allowed($r), 403);
        return response()->view('super-admin-handoff.index', ['destinations' => CrmSuperAdminHandoff::DESTINATIONS], 200, self::HEADERS);
    }

    private const CODE_HEADERS = self::HEADERS + ['Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'"];

    public function issue(Request $r, CrmSuperAdminHandoff $service)
    {
        return response()->view('super-admin-handoff.code', $service->issue($r), 200, self::CODE_HEADERS);
    }
}
