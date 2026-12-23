<?php

namespace App\Http\Controllers;

use App\Services\RaFirstSetup;
use Illuminate\Http\Request;

class RaFirstSetupController extends Controller
{
    public function __invoke(Request $r)
    {
        abort_unless($r->user()->ra_status === 'active' && RaFirstSetup::for($r->user()), 404);
        $skip = $r->validate(['skip' => 'required|boolean'])['skip'];
        RaFirstSetup::skip($r->user(), (bool) $skip);
        return redirect()->route('ra.pos')->withFragment($skip ? 'start' : 'setup');
    }
}
