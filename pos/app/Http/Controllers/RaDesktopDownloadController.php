<?php

namespace App\Http\Controllers;

use App\Support\RaDesktopRelease;
use Illuminate\Http\Request;

class RaDesktopDownloadController extends Controller
{
    public function index()
    {
        return view('ra.desktop.index', ['builds' => RaDesktopRelease::all()]);
    }

    /** Sends the user to the verified installer, or back to the page when that build is not available. */
    public function download(Request $request, string $os)
    {
        $build = RaDesktopRelease::valid($os);
        if (! $build) {
            return redirect()->route('ra.desktop.index')
                ->with('message', (RaDesktopRelease::SYSTEMS[$os] ?? 'This').' desktop app is not available yet.');
        }

        return redirect()->away($build['url']);
    }
}
