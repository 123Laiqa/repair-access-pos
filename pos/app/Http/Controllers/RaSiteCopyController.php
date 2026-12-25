<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\SiteCopy\{SiteCopy, SiteReader};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Moving to a new website theme: the shop's old website against the POS. Owner only; "not found" for shops that are not switched on. */
class RaSiteCopyController extends Controller
{
    private function owner(Request $r): User
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && SiteCopy::on((int) $u->ra_shop_id), 404);
        abort_unless($u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403, 'Only the shop owner can do this.');
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->owner($r); $shop = (int) $u->ra_shop_id; $copy = SiteCopy::latest($shop); $host = SiteCopy::host($shop);
        if ($copy && $copy->status !== 'done' && $copy->host !== $host) $copy = null;
        $s = $copy ? json_decode($copy->state, true) : null; $c = null; $details = [];
        if ($copy?->status === 'read') { $c = SiteCopy::compare($shop, $s['items']); $details = SiteCopy::details($shop, $s['details']); }
        return view('ra.site-copy.index', compact('host', 'copy', 's', 'c', 'details') + ['mark' => $c ? SiteCopy::mark($c) : '', 'saved' => $copy?->status === 'done' ? json_decode($copy->changes, true) : null]);
    }

    public function start(Request $r)
    {
        $u = $this->owner($r); $shop = (int) $u->ra_shop_id; $host = SiteCopy::host($shop); abort_unless($host, 422, 'Your shop has no old website to read.');
        DB::transaction(function () use ($shop, $host, $u) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            DB::table('ra_site_copies')->where('ra_shop_id', $shop)->whereIn('status', ['reading', 'read', 'failed'])->delete(); // an unanswered reading holds nothing worth keeping
            DB::table('ra_site_copies')->insert(['ra_shop_id' => $shop, 'host' => $host, 'state' => json_encode(SiteReader::begin()), 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        SiteCopy::audit($shop, (int) $u->id, 'website.old_site_read', ['host' => $host]);
        return redirect()->route('ra.site-copy');
    }

    /** The page asks for this again and again until the reading is finished. */
    public function step(Request $r)
    {
        $u = $this->owner($r); $copy = SiteCopy::latest((int) $u->ra_shop_id); abort_unless($copy, 404);
        if ($copy->status === 'reading') { abort_unless($copy->host === SiteCopy::host((int) $u->ra_shop_id), 409); $status = SiteReader::step($copy); $copy = SiteCopy::latest((int) $u->ra_shop_id); }
        $s = json_decode($copy->state, true);
        return response()->json(['status' => $copy->status, 'pages' => $s['opened'], 'prices' => count($s['items'])]);
    }

    public function save(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['mark' => 'required|string|size:64', 'answers' => 'required|json|max:900000'], ['answers.required' => 'Choose which prices to keep first.']);
        $a = json_decode($d['answers'], true); $keys = fn ($v) => array_values(array_filter((array) $v, fn ($x) => is_string($x) && strlen($x) < 80));
        if (!is_array($a) || !in_array($a['all'] ?? null, ['web', 'pos'], true)) return back()->withErrors(['answers' => 'Choose which prices to keep first.']);
        $copy = SiteCopy::latest((int) $u->ra_shop_id); abort_unless($copy, 404);
        $n = SiteCopy::save($copy, (int) $u->id, ['all' => $a['all'], 'rows' => array_filter((array) ($a['rows'] ?? []), fn ($x) => in_array($x, ['web', 'pos'], true)), 'add' => $keys($a['add'] ?? []), 'details' => $keys($a['details'] ?? [])], $d['mark']);
        return redirect()->route('ra.site-copy')->with('message', 'Your choices are saved.');
    }

    public function skip(Request $r)
    {
        $u = $this->owner($r); $shop = (int) $u->ra_shop_id; $host = SiteCopy::host($shop); abort_unless($host, 404);
        DB::transaction(function () use ($shop, $host, $u) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            DB::table('ra_site_copies')->where('ra_shop_id', $shop)->whereIn('status', ['reading', 'read', 'failed'])->delete();
            DB::table('ra_site_copies')->insert(['ra_shop_id' => $shop, 'host' => $host, 'status' => 'skipped', 'state' => json_encode(SiteReader::begin()), 'created_by' => $u->id, 'answered_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        });
        SiteCopy::audit($shop, (int) $u->id, 'website.old_site_skipped', ['host' => $host]);
        return redirect()->route('ra.website.themes.golive')->with('message', 'Your new website will use your POS prices.');
    }

    public function undo(Request $r)
    {
        $u = $this->owner($r); $copy = SiteCopy::latest((int) $u->ra_shop_id); abort_unless($copy, 404);
        $kept = SiteCopy::undo($copy, (int) $u->id);
        return redirect()->route('ra.site-copy')->with('message', 'Put back as it was.'.($kept ? ' Prices changed by hand since then: '.$kept.'. We left those as they are.' : '').' Anything we added is switched off.');
    }
}
