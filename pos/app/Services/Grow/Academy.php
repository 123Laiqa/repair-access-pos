<?php

namespace App\Services\Grow;

use App\Services\AgentPro\EvaLessons;
use App\Services\RaSeo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Eva's academy: one central training for all shops, and each shop's own lessons, which only that shop sees. */
final class Academy
{
    public const TOPICS = ['marketing' => 'Marketing', 'google' => 'Google profile', 'seo' => 'Being found (SEO)', 'prices' => 'UK prices', 'towns' => 'Your town', 'shop' => 'Our shop'];
    public const MOST = 60; // a shop's own lessons

    /** Puts the central lessons in. Ones already there keep whatever Super Admin changed. */
    public static function fill(): void
    {
        foreach (require resource_path('grow/lessons.php') as $i => [$key, $topic, $title, $body])
            DB::table('ra_academy_lessons')->insertOrIgnore(['key' => $key, 'topic' => $topic, 'title' => $title, 'body' => $body, 'live' => true, 'sort' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** What this shop sees: the central lessons, then its own. */
    public static function lessons(int $shop): Collection
    {
        $order = array_flip(array_keys(self::TOPICS));
        return DB::table('ra_academy_lessons')->where('live', true)->where(fn ($q) => $q->whereNull('ra_shop_id')->orWhere('ra_shop_id', $shop))->get()
            ->sortBy(fn ($l) => [$order[$l->topic] ?? 9, $l->ra_shop_id ? 1 : 0, $l->sort, $l->id])->values();
    }

    public static function find(int $shop, int $id): object
    {
        return self::lessons($shop)->firstWhere('id', $id) ?? abort(404);
    }

    public static function rules(): array
    {
        return ['topic' => 'required|in:'.implode(',', array_keys(self::TOPICS)), 'title' => 'required|string|max:120', 'body' => 'required|string|max:4000'];
    }

    /** Empty shop: a central lesson, saved by Super Admin. Lessons can be read out by Eva, so nothing private may get in. */
    public static function save(?int $shop, ?int $id, array $d, object $u): int
    {
        $d = ['topic' => $d['topic'], 'title' => trim($d['title']), 'body' => EvaLessons::clean($d['body']), 'user_id' => $u->id, 'updated_at' => now()] + (array_key_exists('live', $d) ? ['live' => (bool) $d['live']] : []);
        EvaLessons::clean($d['title']);
        $mine = fn () => DB::table('ra_academy_lessons')->when($shop, fn ($q) => $q->where('ra_shop_id', $shop), fn ($q) => $q->whereNull('ra_shop_id'));
        if ($id) { abort_unless($mine()->where('id', $id)->exists(), 404); $mine()->where('id', $id)->update($d); return $id; }
        abort_if($shop && $mine()->count() >= self::MOST, 422, 'Your shop has as many lessons as it can keep. Delete an old one first.');
        return DB::table('ra_academy_lessons')->insertGetId($d + ['ra_shop_id' => $shop, 'sort' => 1000, 'created_at' => now()]);
    }

    /** The person's own town goes under the town lessons, so the advice is about their shop. */
    public static function town(int $shop): string
    {
        $city = (string) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->value('city');
        return trim($city) ?: (string) (RaSeo::installed() ? RaSeo::settings($shop)->area : '');
    }

    /** For Eva: what there is to teach. She opens the page and reads the lesson from the screen. */
    public static function forEva(object $u): string
    {
        $have = self::lessons((int) $u->ra_shop_id)->groupBy('topic')->map(fn ($g, $t) => (self::TOPICS[$t] ?? $t).': '.$g->pluck('title')->implode('; '))->implode("\n- ");
        return "\n\n# The academy\nThe Academy page has short lessons for this shop. When the person wants to learn or asks for training, offer one, open Academy, open the lesson, then teach it in your own spoken words, a little at a time. Ask one question at the end to see if it made sense. Say only what the lesson says about prices and rules. The lessons are:\n- $have";
    }
}
