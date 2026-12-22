<?php

namespace App\Http\Controllers;

use App\Services\RaGoogleConnect;
use App\Services\RaGoogleDrive;
use App\Services\RaGoogleDriveSheets;
use App\Services\RaProductImages;
use Illuminate\Validation\ValidationException;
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
        return view('ra.google-drive.index', ['c' => $c, 'files' => $c ? RaGoogleDriveSheets::files($c) : [], 'folders' => $c ? RaGoogleDriveSheets::folders($c) : [],
            'configured' => RaGoogleDrive::configured(), 'photos' => RaProductImages::available() && RaGoogleDrive::pickerKey() !== '' && RaGoogleDrive::pickerAppId() !== '',
            'isOwner' => $r->user()->ra_role === 'owner',
            'held' => DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('status', 'held')->orderBy('id')->limit(200)->get(),
            'log' => DB::table('ra_google_drive_changes')->where('ra_shop_id', $shop)->where('status', '!=', 'held')->orderByDesc('id')->limit(50)->get()]);
    }

    public function connect(Request $r)
    {
        $this->shop($r, ['owner']);
        abort_unless(RaGoogleDrive::configured(), 409, 'Google sign-in is not set up on the server yet.');
        $d = $r->validate(['folder' => ['required', 'string', 'max:80', 'regex:/^[^\/\\\\<>:"|?*]+$/u']]);
        if (RaGoogleConnect::on()) return RaGoogleConnect::begin($r, 'drive', ['folder' => trim($d['folder'])]);
        $state = Str::random(40);
        $r->session()->put('ra_google_drive', ['state' => $state, 'folder' => trim($d['folder'])]);
        return redirect()->away($this->drive->authUrl(route('ra.google-drive.callback'), $state));
    }

    public function callback(Request $r)
    {
        if (RaGoogleConnect::on() && RaGoogleConnect::isOurState($r->query('state'))) return app(RaGoogleConnectController::class)->central($r);
        if (!$r->user()) return redirect()->guest(route('login'));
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

    /** A fresh access token for Google's file picker, in the owner's or manager's own browser only. */
    public function pickerToken(Request $r)
    {
        $shop = $this->shop($r);
        $c = RaGoogleDrive::connection($shop);
        abort_unless($c && $c->folder_id && RaProductImages::available(), 404);
        try {
            $token = $this->drive->pickerToken($c);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
        return response()->json(['token' => $token, 'key' => RaGoogleDrive::pickerKey(), 'app' => RaGoogleDrive::pickerAppId(),
            'folder' => RaGoogleDriveSheets::folders($c)['images'] ?? null])->header('Cache-Control', 'no-store');
    }

    /** Photos picked from the Stock Images folder: matched by SKU or barcode in the file name and stored on ImageKit. */
    public function importPhotos(Request $r)
    {
        $shop = $this->shop($r);
        $c = RaGoogleDrive::connection($shop);
        abort_unless($c && $c->folder_id && RaProductImages::available(), 404);
        $d = $r->validate(['files' => 'required|array|min:1|max:50', 'files.*' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/']]);
        $images = app(RaProductImages::class);
        $done = 0;
        $problems = [];
        foreach (array_unique($d['files']) as $id) {
            try {
                $info = $this->drive->fileInfo($c, $id);
                $name = (string) ($info['name'] ?? $id);
                if (!str_starts_with((string) ($info['mimeType'] ?? ''), 'image/')) { $problems[] = "$name: not a photo."; continue; }
                if ((int) ($info['size'] ?? 0) > (int) config('ra_image_storage.max_bytes')) { $problems[] = "$name: larger than " . round(config('ra_image_storage.max_bytes') / 1048576) . ' MB.'; continue; }
                $product = RaProductImages::match($shop, $name);
                if (!$product) { $problems[] = "$name: no item with that SKU or barcode. Name photos like 12345.jpg or 12345-2.jpg."; continue; }
                $images->store($shop, $product, $this->drive->download($c, $id), $name, 'drive', 'drive:' . $id, $r->user()->id);
                $done++;
            } catch (ValidationException $e) {
                $problems[] = ($name ?? $id) . ': ' . collect($e->errors())->flatten()->first();
            } catch (\RuntimeException $e) {
                $problems[] = ($name ?? $id) . ': ' . $e->getMessage();
            }
        }
        return back()->with('status', $done . ' photo' . ($done === 1 ? '' : 's') . ' added.')->with('photo_problems', array_slice($problems, 0, 50));
    }

    // ---------- Super Admin: the Repair Access Google account that owns shops' reports ----------

    private function superAdmin(Request $r)
    {
        abort_unless(RaGoogleDrive::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function admin(Request $r)
    {
        $this->superAdmin($r);
        return view('ra.admin.google-drive', ['c' => RaGoogleDrive::connection(RaGoogleDrive::PLATFORM), 'configured' => RaGoogleDrive::configured(),
            'shops' => DB::table('ra_google_drive_connections as g')->leftJoin('ra_shops as s', 's.id', '=', 'g.ra_shop_id')->where('g.ra_shop_id', '>', 0)
                ->orderBy('s.name')->get(['s.name', 'g.account_email', 'g.sheets', 'g.last_sync_at', 'g.last_error'])]);
    }

    public function adminConnect(Request $r)
    {
        $this->superAdmin($r);
        abort_unless(RaGoogleDrive::configured(), 409, 'Google sign-in is not set up on the server yet.');
        $state = Str::random(40);
        $r->session()->put('ra_google_drive_admin', $state);
        return redirect()->away($this->drive->authUrl(route('ra.admin.google-drive.callback'), $state));
    }

    public function adminCallback(Request $r)
    {
        $u = $this->superAdmin($r);
        $state = (string) $r->session()->pull('ra_google_drive_admin', '');
        abort_unless($state !== '' && hash_equals($state, (string) $r->query('state')), 403);
        if (!$r->filled('code')) return redirect()->route('ra.admin.google-drive')->withErrors(['google' => 'Google sign-in was cancelled.']);
        try {
            $c = $this->drive->finishPlatform($u, (string) $r->query('code'), route('ra.admin.google-drive.callback'));
        } catch (\RuntimeException $e) {
            return redirect()->route('ra.admin.google-drive')->withErrors(['google' => $e->getMessage()]);
        }
        return redirect()->route('ra.admin.google-drive')->with('status', 'Connected' . ($c->account_email ? ' as ' . $c->account_email : '') . '. Shops\' reports are made in this account at their next sync and shared with them as view only.');
    }

    public function adminDisconnect(Request $r)
    {
        $u = $this->superAdmin($r);
        $this->drive->disconnect($u);
        return back()->with('status', 'Disconnected. Existing report sheets stay in that Google account; reports stop updating until an account is connected again.');
    }
}
