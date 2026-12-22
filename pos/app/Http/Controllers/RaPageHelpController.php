<?php

namespace App\Http\Controllers;

use App\Services\RaPageHelp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Page help: the shop's page (owner answers, manager reads) and our staff's page in Super Admin. */
class RaPageHelpController extends Controller
{
    private function shopUser(Request $r)
    {
        abort_unless(RaPageHelp::enabled(), 404);
        $u = $r->user();
        abort_unless(RaPageHelp::isOwner($u) || ($u->ra_role === 'manager' && $u->ra_status === 'active' && $u->ra_shop_id && !$u->ra_support_grant_id), 403);
        return $u;
    }

    private function staff(Request $r)
    {
        abort_unless(RaPageHelp::enabled(), 404);
        abort_unless(RaPageHelp::isStaff($r->user()), 403);
        return $r->user();
    }

    public function shop(Request $r)
    {
        $u = $this->shopUser($r);
        $shop = (int) $u->ra_shop_id;
        $rows = collect(RaPageHelp::list($shop));
        return view('ra.marketing.page_help', ['isOwner' => RaPageHelp::isOwner($u), 'pages' => RaPageHelp::connected($shop), 'always' => RaPageHelp::always($shop),
            'waiting' => $rows->where('state', 'pending'), 'rows' => $rows->where('state', '!=', 'pending')]);
    }

    public function answer(Request $r, int $id)
    {
        $u = $this->shopUser($r);
        $d = $r->validate(['answer' => 'required|in:yes,no,always']);
        RaPageHelp::answer($u, $id, $d['answer'], 'pos');
        return back()->with('message', ['yes' => 'Thanks. We can go ahead with this one.', 'no' => 'No problem. We won\'t do it.', 'always' => 'Thanks. We won\'t ask again for routine work on this page. You can turn this off here at any time.'][$d['answer']]);
    }

    public function always(Request $r)
    {
        $u = $this->shopUser($r);
        $d = $r->validate(['place' => ['required', Rule::in(array_keys(RaPageHelp::PLACES))], 'on' => 'required|boolean']);
        if ($d['on']) {
            RaPageHelp::allowAlways($u, $d['place'], 'pos');
            return back()->with('message', 'Routine work on '.RaPageHelp::PLACES[$d['place']].' is always allowed.');
        }
        $n = RaPageHelp::stopAlways($u, $d['place'], 'pos');
        return back()->with('message', 'Turned off. We\'ll ask every time.'.($n ? ' '.$n.' job'.($n === 1 ? ' that was waiting has' : 's that were waiting have').' been stopped.' : ''));
    }

    public function stop(Request $r, int $id)
    {
        RaPageHelp::stop($this->shopUser($r), $id);
        return back()->with('message', 'Stopped.');
    }

    public function admin(Request $r)
    {
        $this->staff($r);
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($s) => (object) ['id' => $s->id, 'name' => $s->name, 'pages' => RaPageHelp::connected((int) $s->id)])->filter(fn ($s) => $s->pages)->values();
        $shop = $shops->firstWhere('id', (int) $r->query('shop'));
        return view('ra.marketing.page_help_admin', ['shops' => $shops, 'shop' => $shop, 'rows' => RaPageHelp::list($shop?->id),
            'always' => $shop ? RaPageHelp::always($shop->id) : [],
            'designs' => $shop ? DB::table('ra_design_jobs')->where('ra_shop_id', $shop->id)->where('status', 'done')->orderByDesc('id')->limit(50)->get(['id', 'kind', 'headline', 'prompt']) : [],
            'branches' => $shop ? DB::table('ra_branches')->where('ra_shop_id', $shop->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : []]);
    }

    public function ask(Request $r)
    {
        $u = $this->staff($r);
        $d = $r->validate(['shop_id' => 'required|integer', 'place' => ['required', Rule::in(array_keys(RaPageHelp::PLACES))], 'job' => ['required', Rule::in(array_keys(config('ra_page_help.jobs')))],
            'words' => 'required|string|max:2200', 'design_id' => 'nullable|integer', 'branch_id' => 'nullable|integer', 'request_key' => 'required|uuid']);
        $id = RaPageHelp::ask($u, (int) $d['shop_id'], $d);
        $ok = DB::table('ra_page_help_requests')->where('id', $id)->value('status') === 'approved';
        return redirect()->route('ra.admin.page_help', ['shop' => $d['shop_id']])->with('message', $ok ? 'The owner always allows this. You can go ahead.' : 'Sent. The owner has been asked.');
    }

    public function withdraw(Request $r, int $id)
    {
        RaPageHelp::withdraw($this->staff($r), $id);
        return back()->with('message', 'Taken back.');
    }

    public function finish(Request $r, int $id)
    {
        $u = $this->staff($r);
        RaPageHelp::finish($u, $id, $r->validate(['note' => 'required|string|max:2000'], ['note.required' => 'Write down what you changed.'])['note']);
        return back()->with('message', 'Saved. The shop can see what was changed.');
    }
}
