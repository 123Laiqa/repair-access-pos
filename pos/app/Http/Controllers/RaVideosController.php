<?php

namespace App\Http\Controllers;

use App\Services\Videos\RaVideos as V;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;

class RaVideosController extends Controller
{
    private function staff(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && V::on((int) $u->ra_shop_id), 404);
        abort_unless(in_array($u->ra_role, ['owner', 'manager'], true) && $u->ra_status === 'active' && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function video(Request $r, int $id): object
    {
        $v = V::find((int) $this->staff($r)->ra_shop_id, $id);
        abort_unless($v, 404);
        return $v;
    }

    private static function pieceRules(): array
    {
        return ['piece' => 'required|file|max:2048', 'at' => 'required|integer|min:0|max:200000000', 'last' => 'required|boolean'];
    }

    public function index(Request $r)
    {
        $shop = (int) $this->staff($r)->ra_shop_id;
        $mine = DB::table('ra_videos')->where('ra_shop_id', $shop)->whereNotNull('final_mime')->orderByDesc('id')->get(['id', 'template', 'final_mime', 'created_at']);
        return response()->view('ra.videos.index', ['templates' => V::templates(), 'shop' => V::shop($shop), 'mine' => $mine, 'store' => \App\Services\Grow\VideoStore::for($r->user()) ? \App\Services\Grow\VideoStore::list($shop) : null])->header('Cache-Control', 'no-store, private');
    }

    public function begin(Request $r)
    {
        $u = $this->staff($r);
        $ready = array_keys(array_filter(config('ra_videos.templates'), fn ($t) => empty($t['soon'])));
        $d = $r->validate(['template' => ['required', Rule::in($ready)]]);
        [$id, $secret] = V::begin($u, $d['template']);
        return response()->json(['id' => $id, 'film' => route('ra.film', $secret)])->header('Cache-Control', 'no-store, private');
    }

    public function link(Request $r, int $id)
    {
        $v = $this->video($r, $id);
        abort_if($v->final_mime, 409);
        return response()->json(['id' => $id, 'film' => route('ra.film', V::filmAgain($v))])->header('Cache-Control', 'no-store, private');
    }

    public function state(Request $r, int $id)
    {
        $v = $this->video($r, $id);
        return response()->json(['clip' => (bool) $v->clip_mime, 'opened' => (bool) $v->film_seen_at, 'expired' => !$v->clip_mime && $v->film_until && now()->gte($v->film_until)])->header('Cache-Control', 'no-store, private');
    }

    public function piece(Request $r, int $id)
    {
        $v = $this->video($r, $id);
        $d = $r->validate(self::pieceRules());
        return response()->json(['have' => V::piece($v, 'final', $r->file('piece'), (int) $d['at'], (bool) $d['last'])]);
    }

    public function file(Request $r, int $id, string $kind)
    {
        $v = $this->video($r, $id);
        $mime = $kind === 'clip' ? $v->clip_mime : $v->final_mime;
        abort_unless($mime && Storage::disk('local')->exists(V::path($v, $kind)), 404);
        $ext = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'][$mime];
        $res = response()->file(Storage::disk('local')->path(V::path($v, $kind)), ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; media-src 'self'; sandbox"]);
        return $r->boolean('download') ? $res->setContentDisposition('attachment', "{$v->template}-{$v->id}.$ext") : $res;
    }

    public function stars(Request $r, int $id)
    {
        $v = $this->video($r, $id);
        abort_unless($v->final_mime, 409);
        DB::table('ra_videos')->where('id', $v->id)->update(['stars' => $r->validate(['stars' => 'required|integer|between:1,5'])['stars'], 'updated_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function delete(Request $r, int $id)
    {
        $v = $this->video($r, $id);
        V::delete((int) $v->ra_shop_id, $id);
        return response()->json(['ok' => true]);
    }

    // ---- The phone's page: no sign-in, one clip, 15 minutes ----

    public function film(string $secret)
    {
        $v = V::byLink($secret);
        if ($v && !$v->film_seen_at) DB::table('ra_videos')->where('id', $v->id)->update(['film_seen_at' => now()]);
        $t = $v && !$v->clip_mime ? config("ra_videos.templates.{$v->template}") : null;
        return response()->view('ra.videos.film', ['t' => $t, 'secret' => $secret, 'used' => (bool) ($v->clip_mime ?? false)], $t ? 200 : 410)
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex']);
    }

    public function filmPiece(Request $r, string $secret)
    {
        $v = V::byLink($secret);
        abort_unless($v, 410, 'This filming link has run out. Get a new one on the computer.');
        $d = $r->validate(self::pieceRules());
        // The answer to the last piece may have been lost on the way: the clip is there, so say so.
        if ($v->clip_mime) return response()->json(['have' => (int) $d['at'] + $r->file('piece')->getSize()]);
        return response()->json(['have' => V::piece($v, 'clip', $r->file('piece'), (int) $d['at'], (bool) $d['last'])]);
    }
}
