<?php

namespace App\Http\Controllers;

use App\Services\Grow\{Academy, Grow, OwnDomain, SeoWork, VideoStore};
use App\Services\Videos\RaVideos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};

/** The shop's side of the six call ideas: the academy, its own website address, SEO work and the shared video store. */
final class RaGrowController extends Controller
{
    private function staff(Request $r, string $what): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && Grow::shop($what, (int) $u->ra_shop_id), 404);
        abort_unless(Grow::for($what, $u), 403);
        return $u;
    }

    // ---- Academy ----

    public function academy(Request $r)
    {
        $u = $this->staff($r, 'academy');
        $lessons = Academy::lessons((int) $u->ra_shop_id);
        return view('ra.grow.academy', ['topics' => $lessons->groupBy('topic'), 'all' => $lessons->count(), 'done' => DB::table('ra_academy_done')->where('user_id', $u->id)->whereIn('lesson_id', $lessons->pluck('id'))->pluck('lesson_id')->flip()]);
    }

    public function lesson(Request $r, int $id)
    {
        $u = $this->staff($r, 'academy'); $shop = (int) $u->ra_shop_id; $l = Academy::find($shop, $id); $all = Academy::lessons($shop);
        $at = $all->search(fn ($x) => $x->id === $l->id);
        return view('ra.grow.lesson', ['l' => $l, 'next' => $all[$at + 1] ?? null, 'town' => $l->topic === 'towns' ? Academy::town($shop) : '', 'done' => DB::table('ra_academy_done')->where('user_id', $u->id)->where('lesson_id', $id)->exists()]);
    }

    public function saveLesson(Request $r)
    {
        $u = $this->staff($r, 'academy');
        $d = $r->validate(Academy::rules() + ['id' => 'nullable|integer']);
        $id = Academy::save((int) $u->ra_shop_id, (int) ($d['id'] ?? 0) ?: null, $d, $u);
        return redirect()->route('ra.academy.lesson', $id)->with('message', 'Lesson saved. Only your shop sees it.');
    }

    public function done(Request $r, int $id)
    {
        $u = $this->staff($r, 'academy'); Academy::find((int) $u->ra_shop_id, $id);
        DB::table('ra_academy_done')->insertOrIgnore(['user_id' => $u->id, 'lesson_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.academy');
    }

    public function deleteLesson(Request $r, int $id)
    {
        $u = $this->staff($r, 'academy');
        abort_unless(DB::table('ra_academy_lessons')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->delete(), 404);
        DB::table('ra_academy_done')->where('lesson_id', $id)->delete();
        return redirect()->route('ra.academy')->with('message', 'Lesson deleted.');
    }

    // ---- Own website address ----

    public function domain(Request $r)
    {
        $u = $this->staff($r, 'domain');
        return view('ra.grow.domain', ['c' => OwnDomain::choice((int) $u->ra_shop_id), 'has' => OwnDomain::has((int) $u->ra_shop_id)]);
    }

    public function saveDomain(Request $r)
    {
        $u = $this->staff($r, 'domain');
        $d = $r->validate(['domain' => 'required|string|max:120', 'owned' => 'nullable|boolean']);
        $name = OwnDomain::save($u, $d['domain'], (bool) ($d['owned'] ?? false));
        return redirect()->route('ra.domain')->with('message', "Saved: $name. Nothing has been bought.");
    }

    public function laterDomain(Request $r)
    {
        $this->staff($r, 'domain');
        $r->session()->put('ra_domain_later', true); // until the next sign-in
        return back();
    }

    // ---- SEO work ----

    public function seo(Request $r)
    {
        $u = RaSeoSettingsController::admin($r); $shop = (int) $u->ra_shop_id;
        abort_unless($level = SeoWork::level($shop), 404);
        $w = DB::table('ra_seo_work')->where('ra_shop_id', $shop)->first();
        return view('ra.grow.seo', ['level' => SeoWork::LEVELS[$level], 'plus' => $level === 'plus', 'w' => $w, 'needs' => (array) json_decode((string) $w->needs, true), 'log' => DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(100)->get()]);
    }

    public function seoUndo(Request $r, int $id)
    {
        $u = RaSeoSettingsController::admin($r);
        abort_unless(SeoWork::level((int) $u->ra_shop_id), 404);
        SeoWork::undo((int) $u->ra_shop_id, $id);
        Grow::audit($u, 'seo.work_undone', ['log' => $id]);
        return redirect()->route('ra.seo.work')->with('message', 'Put back. We will leave that page alone from now on.');
    }

    // ---- Shared video store ----

    private function store(Request $r): object
    {
        $u = $this->staff($r, 'videos');
        abort_unless(VideoStore::for($u), 404);
        return $u;
    }

    public function offerVideo(Request $r, int $id)
    {
        $u = $this->store($r); $shop = (int) $u->ra_shop_id; $v = RaVideos::find($shop, $id);
        abort_unless($v && $v->final_mime, 404);
        $d = $r->validate(['piece' => 'required|file|max:2048', 'at' => 'required|integer|min:0|max:200000000', 'last' => 'required|boolean', 'title' => 'required|string|max:80', 'agreed' => 'accepted'], ['agreed.accepted' => 'Tick the box to say everyone in the video agreed.']);
        abort_if(DB::table('ra_video_shares')->where('ra_video_id', $id)->where('status', '!=', 'down')->exists(), 409, 'This one is in the store already.');
        abort_if(VideoStore::full($shop), 422, 'You have '.VideoStore::MOST.' videos in the store, the most a shop can have.');
        $have = RaVideos::piece($v, 'share', $r->file('piece'), (int) $d['at'], (bool) $d['last']);
        if ($d['last'] && Storage::disk('local')->exists(RaVideos::path($v, 'share'))) {
            VideoStore::offered($v, trim($d['title']), (int) $u->id);
            Grow::audit($u, 'videos.offered', ['video' => $id, 'everyone_agreed' => true]);
        }
        return response()->json(['have' => $have]);
    }

    public static function clipFile(object $s)
    {
        abort_unless(Storage::disk('local')->exists(VideoStore::path($s)), 404);
        return response()->file(Storage::disk('local')->path(VideoStore::path($s)), ['Content-Type' => $s->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; media-src 'self'; sandbox"]);
    }

    public function storeClip(Request $r, int $id)
    {
        return self::clipFile(VideoStore::clip((int) $this->store($r)->ra_shop_id, $id));
    }

    public function storeUsed(Request $r, int $id)
    {
        VideoStore::used((int) $this->store($r)->ra_shop_id, $id, (int) $r->validate(['video' => 'required|integer'])['video']);
        return response()->json(['ok' => true]);
    }

    public function storeDown(Request $r, int $id)
    {
        $u = $this->store($r); $s = VideoStore::clip((int) $u->ra_shop_id, $id);
        abort_unless((int) $s->ra_shop_id === (int) $u->ra_shop_id, 404);
        VideoStore::down($s);
        Grow::audit($u, 'videos.taken_down', ['share' => $id]);
        return response()->json(['ok' => true]);
    }
}
