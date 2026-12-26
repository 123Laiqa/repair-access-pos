<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Marketing\Social\{FacebookSell, Facts};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Sell on Facebook: the listing Eva wrote, ready for the person to post. Shops not in RA_FACEBOOK_SELL_SHOPS get "not found". */
class RaFacebookSellController extends Controller
{
    private function person(Request $r): User
    {
        $u = $r->user(); abort_unless($u && FacebookSell::on((int) $u->ra_shop_id), 404); abort_unless(FacebookSell::for($u), 403);
        return $u;
    }

    private function listing(User $u, int $id): object
    {
        abort_unless($l = FacebookSell::find((int) $u->ra_shop_id, $id), 404);
        return $l;
    }

    public function index(Request $r)
    {
        $u = $this->person($r); $shop = (int) $u->ra_shop_id; $find = trim((string) ($r->validate(['find' => 'nullable|string|max:80'])['find'] ?? ''));
        $all = FacebookSell::all($shop); $phones = $find !== '' ? FacebookSell::match($shop, $find) : FacebookSell::phones($shop);

        return view('ra.marketing.social.sell', ['page' => 'sell', 'u' => $u, 'all' => $all, 'find' => $find, 'phones' => $phones->whereNotIn('id', $all->pluck('ra_product_id'))->take(60)]);
    }

    public function write(Request $r)
    {
        $u = $this->person($r); $d = $r->validate(['phone' => 'required|integer', 'extra' => 'nullable|string|max:300', 'again' => 'nullable|boolean']);
        return redirect()->route('ra.social.sell.one', FacebookSell::write($u, (int) $d['phone'], $d['extra'] ?? null, (bool) ($d['again'] ?? false))->id)->with('message', 'Eva wrote it. Check it, add your photos, then post it on Facebook.');
    }

    public function show(Request $r, int $id)
    {
        $u = $this->person($r);
        return view('ra.marketing.social.sell_one', ['page' => 'sell', 'u' => $u, 'l' => $this->listing($u, $id), 'shop' => Facts::shop((int) $u->ra_shop_id)]);
    }

    public function save(Request $r, int $id)
    {
        $u = $this->person($r); $l = $this->listing($u, $id);
        $d = $r->validate(['do' => 'nullable|in:listed,unlisted,page_on,page_off', 'title' => 'required_without:do|string|max:100', 'words' => 'required_without:do|string|max:4000', 'condition' => ['nullable', Rule::in(array_keys(FacebookSell::CONDITIONS))]]);
        $do = $d['do'] ?? null;
        if ($do) FacebookSell::mark((int) $u->ra_shop_id, $l->id, str_ends_with($do, 'listed') ? 'listed_at' : 'page_at', in_array($do, ['listed', 'page_on'], true)); else FacebookSell::save((int) $u->ra_shop_id, $l->id, $d);

        return redirect()->route('ra.social.sell.one', $l->id)->with('message', match ($do) { 'listed' => 'Noted: you put it on Facebook.', 'unlisted' => 'Noted: it is off Facebook.', 'page_on' => 'It is on the pretend Page.', 'page_off' => 'It is off the pretend Page.', default => 'Saved.' });
    }

    public function addPhotos(Request $r, int $id)
    {
        $u = $this->person($r); $this->listing($u, $id);
        $r->validate(['photos' => 'required|array|max:10', 'photos.*' => 'file|mimes:jpg,jpeg,png,webp|max:12288'], ['photos.required' => 'Choose a photo first.', 'photos.*.max' => 'That photo is too big. Use one under 12 MB.']);
        FacebookSell::addPhotos($u, $id, $r->file('photos'));

        return redirect()->route('ra.social.sell.one', $id)->with('message', 'Your photos are on it.');
    }

    public function dropPhoto(Request $r, int $id, int $photo)
    {
        $u = $this->person($r); $this->listing($u, $id); FacebookSell::dropPhoto((int) $u->ra_shop_id, $id, $photo);
        return redirect()->route('ra.social.sell.one', $id)->with('message', 'That photo is off.');
    }

    public function photo(Request $r, int $id, int $photo)
    {
        $u = $this->person($r); abort_unless($j = FacebookSell::photo($this->listing($u, $id), $photo), 404);
        return response(Storage::disk('local')->get($j->result_path), 200, ['Content-Type' => $j->result_mime, 'Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff']
            + ($r->boolean('save') ? ['Content-Disposition' => 'attachment; filename="phone-'.$photo.'.'.($j->result_mime === 'image/png' ? 'png' : 'jpg').'"'] : []));
    }

    /** Eva: she names the phone, we write it. She hears its name and selling price back, nothing else. */
    public function eva(Request $r)
    {
        $u = $this->person($r); abort_unless(FacebookSell::forEva($u), 404); $d = $r->validate(['phone' => 'required|string|max:120', 'extra' => 'nullable|string|max:300']); $hits = FacebookSell::match((int) $u->ra_shop_id, $d['phone']);
        if ($hits->isEmpty()) $out = ['error' => 'No phone in stock with a price matches that. Ask which phone, or say it needs to be in stock with a price first.'];
        elseif ($hits->count() > 1) $out = ['ask' => 'More than one matches. Ask which one, then call this again with its full name.', 'phones' => $hits->take(6)->map(fn ($p) => trim("$p->name ".($p->storage_gb && !str_contains($p->name, (string) $p->storage_gb) ? "{$p->storage_gb}GB " : '').(stripos($p->name, (string) $p->colour) === false ? $p->colour : '')).', '.Facts::pounds($p->pence))->all()];
        else {
            $l = FacebookSell::write($u, (int) $hits[0]->id, $d['extra'] ?? null);
            $out = ['result' => "The listing is on their screen: $l->title, $l->price. ".($l->page_at ? 'It is also on the pretend Facebook Page, inside the POS only. ' : '').(count($l->photos) ? 'It has '.count($l->photos).' photos. ' : 'It has no photos yet: they add their own photos of this phone. ').'It is not on Facebook: they post it there themselves.', 'url' => route('ra.social.sell.one', $l->id, false)];
        }
        return response()->json(['ok' => true] + $out)->header('Cache-Control', 'no-store, private');
    }
}
