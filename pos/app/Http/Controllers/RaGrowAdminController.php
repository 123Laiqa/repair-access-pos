<?php

namespace App\Http\Controllers;

use App\Services\Grow\{Academy, Grow, OwnDomain, SeoWork, VideoStore};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\Rule;

/** Super Admin: website addresses shops asked for, clips waiting for the video store, SEO levels and the central lessons. */
final class RaGrowAdminController extends Controller
{
    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        abort_unless(Schema::hasTable('ra_seo_work_log'), 404);
        return $u;
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $name = fn ($t) => DB::table("$t as t")->join('ra_shops as s', 's.id', '=', 't.ra_shop_id');
        return view('ra.grow.admin', ['domains' => $name('ra_domain_choices')->orderByDesc('t.updated_at')->get(['t.*', 's.name as shop']),
            'videos' => $name('ra_video_shares')->where('t.status', '!=', 'down')->orderByRaw("case t.status when 'waiting' then 0 else 1 end")->orderByDesc('t.id')->limit(200)->get(['t.*', 's.name as shop']),
            'shops' => DB::table('ra_shops as s')->leftJoin('ra_seo_work as w', 'w.ra_shop_id', '=', 's.id')->where('s.status', 'approved')->orderBy('s.name')->get(['s.id', 's.name', 'w.level', 'w.ran_at'])]);
    }

    public function domain(Request $r, int $id)
    {
        $u = $this->admin($r);
        $d = $r->validate(['status' => ['required', Rule::in(array_keys(OwnDomain::STATUS))]]);
        $c = DB::table('ra_domain_choices')->where('id', $id)->first(); abort_unless($c, 404);
        DB::table('ra_domain_choices')->where('id', $id)->update(['status' => $d['status'], 'updated_at' => now()]);
        Grow::audit($u, 'domain.status', ['shop' => (int) $c->ra_shop_id, 'status' => $d['status']]);
        return redirect()->route('ra.admin.grow')->with('message', 'Saved. The shop sees it in its POS. Nothing was bought.');
    }

    public function seo(Request $r)
    {
        $u = $this->admin($r);
        $d = $r->validate(['shop' => ['required', 'integer', Rule::exists('ra_shops', 'id')->where('status', 'approved')], 'level' => ['nullable', Rule::in(array_keys(SeoWork::LEVELS))]]);
        SeoWork::set((int) $d['shop'], $d['level'] ?? null, (int) $u->id);
        Grow::audit($u, 'seo.work_level', ['shop' => (int) $d['shop'], 'level' => $d['level'] ?? null]);
        return redirect()->route('ra.admin.grow')->with('message', 'Saved. The shop is not charged. The work runs each night.');
    }

    public function clip(Request $r, int $id)
    {
        $this->admin($r);
        $s = DB::table('ra_video_shares')->where('id', $id)->where('status', '!=', 'down')->first(); abort_unless($s, 404);
        return RaGrowController::clipFile($s);
    }

    public function video(Request $r, int $id)
    {
        $u = $this->admin($r);
        $d = $r->validate(['do' => 'required|in:live,down']);
        $s = DB::table('ra_video_shares')->where('id', $id)->where('status', '!=', 'down')->first(); abort_unless($s, 404);
        if ($d['do'] === 'live') DB::table('ra_video_shares')->where('id', $id)->update(['status' => 'live', 'updated_at' => now()]); else VideoStore::down($s);
        Grow::audit($u, 'videos.checked', ['shop' => (int) $s->ra_shop_id, 'share' => $id, 'to' => $d['do']]);
        return redirect()->route('ra.admin.grow')->with('message', $d['do'] === 'live' ? 'In the store. Every shop with the video store can use it.' : 'Taken out of the store, and the clip is deleted.');
    }

    public function academy(Request $r)
    {
        $this->admin($r);
        return view('ra.grow.admin_academy', ['lessons' => DB::table('ra_academy_lessons')->whereNull('ra_shop_id')->orderBy('sort')->orderBy('id')->get()]);
    }

    public function saveLesson(Request $r)
    {
        $u = $this->admin($r);
        $d = $r->validate(Academy::rules() + ['id' => 'nullable|integer', 'live' => 'nullable|boolean']);
        abort_if($d['topic'] === 'shop', 422, 'Choose another topic: "Our shop" is for each shop\'s own lessons.');
        $id = Academy::save(null, (int) ($d['id'] ?? 0) ?: null, ['live' => (bool) ($d['live'] ?? false)] + $d, $u);
        Grow::audit($u, 'academy.central_saved', ['lesson' => $id]);
        return redirect()->route('ra.admin.academy')->with('message', 'Lesson saved for all shops.');
    }
}
