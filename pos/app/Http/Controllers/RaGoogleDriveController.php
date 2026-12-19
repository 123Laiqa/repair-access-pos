<?php

namespace App\Http\Controllers;

use App\Services\RaGoogleDrive;
use App\Services\RaGoogleDriveSheets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Integrations → Google Drive and Sheets. Owner connects; owner and manager sync and approve held changes. */
class RaGoogleDriveController extends Controller
{
    public function __construct(private RaGoogleDrive $drive, private RaGoogleDriveSheets $sheets) {}

    private function shop(Request $r, array $roles = ['owner', 'manager']): int
    {
        abort_unless(RaGoogleDrive::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, $roles, true) && !$u->ra_support_grant_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $c = RaGoogleDrive::connection($shop);
        return view('ra.google-drive.index', ['c' => $c, 'sheets' => $c ? RaGoogleDriveSheets::sheets($c) : [], 'configured' => RaGoogleDrive::configured(),
            'isOwner' => $r->user()->ra_role === 'owner',
            'held' => DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('status', 'held')->orderBy('id')->limit(200)->get(),
            'log' => DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('status', '!=', 'held')->orderByDesc('id')->limit(50)->get()]);
    }

    public function connect(Request $r)
    {
        $this->shop($r, ['owner']);
        abort_unless(RaGoogleDrive::configured(), 409, 'Google sign-in is not set up on the server yet.');
        $d = $r->validate(['folder' => ['required', 'string', 'max:80', 'regex:/^[^\/\\\\<>:"|?*]+$/u']]);
        $state = Str::random(40);
        $r->session()->put('ra_google_drive', ['state' => $state, 'folder' => trim($d['folder'])]);
        return redirect()->away($this->drive->authUrl(route('ra.google-drive.callback'), $state));
    }

    public function callback(Request $r)
    {
        $this->shop($r, ['owner']);
        $s = (array) $r->session()->pull('ra_google_drive', []);
        abort_unless(($s['state'] ?? '') !== '' && hash_equals((string) $s['state'], (string) $r->query('state')), 403);
        if (!$r->filled('code')) return redirect()->route('ra.google-drive')->withErrors(['google' => 'Google sign-in was cancelled.']);
        try {
            $c = $this->drive->finish($r->user(), (string) $r->query('code'), route('ra.google-drive.callback'), (string) $s['folder']);
        } catch (\RuntimeException $e) {
            return redirect()->route('ra.google-drive')->withErrors(['google' => $e->getMessage()]);
        }
        return redirect()->route('ra.google-drive')->with('status', 'Connected' . ($c->account_email ? ' as ' . $c->account_email : '') . '. The "' . $c->folder_name . '" folder and its sheets are in your Google Drive.');
    }

    public function sync(Request $r)
    {
        $shop = $this->shop($r);
        $c = RaGoogleDrive::connection($shop);
        abort_unless($c && $c->folder_id, 404);
        try {
            $n = $this->sheets->sync($c, true);
        } catch (\RuntimeException $e) {
            DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['last_error' => Str::limit($e->getMessage(), 250, '')]);
            return back()->withErrors(['google' => $e->getMessage()]);
        }
        return back()->with('status', "Synced: {$n['applied']} updated, {$n['held']} waiting for approval, {$n['rejected']} rejected.");
    }

    /** Rewrites every sheet from the POS. Edits not yet read are read first, so nothing typed in a sheet is lost. */
    public function refresh(Request $r)
    {
        $shop = $this->shop($r);
        $c = RaGoogleDrive::connection($shop);
        abort_unless($c && $c->folder_id, 404);
        try {
            $this->sheets->sync($c, true);
            $this->sheets->exportAll(RaGoogleDrive::connection($shop));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['google' => $e->getMessage()]);
        }
        return back()->with('status', 'Sheets rewritten from the POS.');
    }

    public function decide(Request $r, int $id)
    {
        $this->shop($r);
        $msg = $this->sheets->decide($r->user(), $id, $r->input('decision') === 'approve');
        return back()->with('status', $msg);
    }

    public function disconnect(Request $r)
    {
        $this->shop($r, ['owner']);
        $this->drive->disconnect($r->user());
        return back()->with('status', 'Google Drive disconnected. The folder and sheets stay in your Google Drive.');
    }
}
