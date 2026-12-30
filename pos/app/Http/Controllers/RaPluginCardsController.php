<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaPluginCards;
use Illuminate\Http\Request;

/** Buttons on the Plugins cards: get it, ask for it, and the owner's answers. Every right is checked here, not only on the page. */
final class RaPluginCardsController extends Controller
{
    private const RULES = ['kind' => 'required|in:feature,app,plan,service,product', 'item' => 'required|string|max:80'];

    private function user(Request $r, bool $owner = false): User
    {
        $u = $r->user();
        abort_unless(RaPluginCards::on($u), 404);
        abort_if($owner && $u->ra_role !== 'owner', 403);
        return $u;
    }

    private function back(array $done)
    {
        [$message, $url] = $done;
        return $url ? redirect()->away($url) : redirect()->route('ra.features.shop')->with('message', $message);
    }

    public function get(Request $r)
    {
        $u = $this->user($r);
        abort_unless(RaPluginCards::mayBuy($u), 403);
        $d = $r->validate(self::RULES);
        abort_if($d['kind'] === 'app' && $u->ra_role !== 'owner', 403);   // connecting an outside account stays with the owner
        return $this->back(RaPluginCards::get((int) $u->ra_shop_id, $d['kind'], $d['item'], $u));
    }

    public function ask(Request $r)
    {
        $u = $this->user($r);
        abort_if($u->ra_role === 'owner', 403);
        $d = $r->validate(self::RULES + ['note' => 'nullable|string|max:200']);
        return $this->back([RaPluginCards::ask($u, $d['kind'], $d['item'], $d['note'] ?? null), null]);
    }

    public function answer(Request $r, int $id)
    {
        $u = $this->user($r, true);
        $d = $r->validate(['yes' => 'required|boolean', 'price' => 'required|string|max:120']);
        return $this->back(RaPluginCards::answer($u, $id, (bool) $d['yes'], $d['price']));
    }

    public function managers(Request $r)
    {
        $u = $this->user($r, true);
        $r->validate(['on' => 'required|boolean']);
        RaPluginCards::letManagers($u, $r->boolean('on'));
        return $this->back([$r->boolean('on') ? 'Managers can now switch plugins on and buy them.' : 'Managers now ask you first.', null]);
    }
}
