<?php

namespace App\Http\Controllers;

use App\Services\Marketing\AdsCallsDashboard;
use App\Services\{RaBankTransfer, RaMarketingPlans};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Marketing plans (shop and Super Admin) and the Marketing Studio chat. Owner's list, 18 Dec 2026, item 2. */
class RaMarketingPlansController extends Controller
{
    private function staff(Request $r, bool $ownerOnly = false): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, $ownerOnly ? ['owner'] : ['owner', 'manager'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function superAdmin(Request $r): object
    {
        abort_unless(RaMarketingPlans::plansOn(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    // ---- shop: plans ------------------------------------------------------------------------------------------

    public function plans(Request $r)
    {
        abort_unless(RaMarketingPlans::plansOn(), 404);
        $u = $this->staff($r);
        $plans = RaMarketingPlans::plans();
        return view('ra.marketing.plans', ['jobsIn' => \App\Services\ShopJobs\ShopJobs::open((int) $u->ra_shop_id) ? \App\Services\ShopJobs\ShopJobs::inPlans() : [], 'agent' => $plans->filter(fn ($p) => str_starts_with((string) $p->key, 'agent-')),
            'groups' => $plans->reject(fn ($p) => str_starts_with((string) $p->key, 'agent-'))->groupBy(fn ($p) => RaMarketingPlans::serviceOf($p)), 'plans' => $plans,
            'open' => $open = RaMarketingPlans::openRequests((int) $u->ra_shop_id)->keyBy('plan_id'), 'isOwner' => $u->ra_role === 'owner',
            'bank' => $bank = $u->ra_role === 'owner' && RaBankTransfer::plansOpen((int) $u->ra_shop_id),
            'due' => $bank ? $open->map(fn ($q) => RaBankTransfer::waitingFor((int) $q->id))->filter() : collect()]);
    }

    /** Records the shop's choice. Nothing is charged: Repair Access arranges payment and then switches the plan on. */
    public function choose(Request $r)
    {
        abort_unless(RaMarketingPlans::plansOn(), 404);
        $u = $this->staff($r, true);
        $shop = (int) $u->ra_shop_id;
        $d = $r->validate(['plan_id' => 'required|integer']);
        $plan = DB::table('ra_marketing_plans')->where('id', $d['plan_id'])->where('active', true)->first();
        abort_unless($plan, 404);
        if ($plan->price_pence === null) return back()->withErrors(['plan_id' => 'This plan has no price yet, so it can’t be chosen.']);
        RaMarketingPlans::choose($shop, $plan, (int) $u->id);
        return back()->with('message', 'Thanks. Your choice of '.$plan->name.' is saved. Repair Access will contact you to set up payment, and nothing is charged until then.');
    }

    // ---- shop: Google Ads sample window ----------------------------------------------------------------------

    /** Approved design, 18 Dec 2026. Never mix the sample with connected data. */
    public function adsSample(Request $r)
    {
        if (AdsCallsDashboard::enabled()) {
            $user = $this->staff($r);
            $link = AdsCallsDashboard::connection($user);
            abort_unless($link, 403);
            return response()->view('ra.marketing.ads_sample', AdsCallsDashboard::data($link))
                ->header('Cache-Control', 'private, no-store');
        }
        abort_unless(RaMarketingPlans::adsSampleOn(), 404);
        $u = $this->staff($r);
        $rows = RaMarketingPlans::adsSampleRows();
        return view('ra.marketing.ads_sample', ['rows' => $rows, 'campaigns' => RaMarketingPlans::ADS_SAMPLE_CAMPAIGNS,
            'calls' => collect($rows)->where('action', 'call')->count(), 'directions' => collect($rows)->where('action', 'directions')->count(),
            'spentPence' => collect($rows)->sum('cost_pence'), 'isOwner' => $u->ra_role === 'owner',
            'canConnect' => \App\Services\RaMarketing::adsOn()]);
    }

    // ---- shop: Studio chat ------------------------------------------------------------------------------------

    public function chat(Request $r, ?int $id = null)
    {
        abort_unless(RaMarketingPlans::chatOn(), 404);
        $u = $this->staff($r);
        $shop = (int) $u->ra_shop_id;
        $chats = DB::table('ra_marketing_studio_chats')->where('ra_shop_id', $shop)->where('user_id', $u->id)->orderByDesc('updated_at')->limit(50)->get();
        $starter = is_string($r->query('starter')) && isset(RaMarketingPlans::STARTER_CHATS[$r->query('starter')]) ? $r->query('starter') : null;
        $chat = $id ? $chats->firstWhere('id', $id) : null;
        abort_if($id && !$chat, 404);
        $messages = $chat ? DB::table('ra_marketing_studio_messages')->where('chat_id', $chat->id)->orderBy('id')->get() : collect();
        if (!$chat && !$starter && $chats->isEmpty()) $starter = 'welcome';
        return view('ra.marketing.studio_chat', ['chats' => $chats, 'chat' => $chat, 'messages' => $messages, 'starter' => $starter,
            'starters' => RaMarketingPlans::STARTER_CHATS, 'prompts' => RaMarketingPlans::SAMPLE_PROMPTS, 'subscribed' => RaMarketingPlans::subscribed($shop),
            'plansOn' => RaMarketingPlans::plansOn()]);
    }

    public function send(Request $r)
    {
        abort_unless(RaMarketingPlans::chatOn(), 404);
        $u = $this->staff($r);
        $shop = (int) $u->ra_shop_id;
        $d = $r->validate(['message' => 'required|string|max:2000', 'chat_id' => 'nullable|integer']);
        $text = trim($d['message']);
        $chatId = null;
        if (!empty($d['chat_id'])) {
            $chatId = DB::table('ra_marketing_studio_chats')->where('id', $d['chat_id'])->where('ra_shop_id', $shop)->where('user_id', $u->id)->value('id');
            abort_unless($chatId, 404);
        }
        DB::transaction(function () use (&$chatId, $shop, $u, $text) {
            if (!$chatId) $chatId = DB::table('ra_marketing_studio_chats')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $u->id,
                'title' => Str::limit($text, 60), 'created_at' => now(), 'updated_at' => now()]);
            $now = now();
            DB::table('ra_marketing_studio_messages')->insert([
                ['chat_id' => $chatId, 'ra_shop_id' => $shop, 'role' => 'user', 'body' => $text, 'created_at' => $now, 'updated_at' => $now],
                ['chat_id' => $chatId, 'ra_shop_id' => $shop, 'role' => 'assistant', 'body' => RaMarketingPlans::reply($shop), 'created_at' => $now, 'updated_at' => $now],
            ]);
            DB::table('ra_marketing_studio_chats')->where('id', $chatId)->update(['updated_at' => $now]);
        });
        return redirect()->route('ra.marketing.chat', ['id' => $chatId]);
    }

    // ---- Super Admin ------------------------------------------------------------------------------------------

    public function adminPlans(Request $r)
    {
        $this->superAdmin($r);
        $requests = DB::table('ra_marketing_plan_requests as q')->join('ra_shops as s', 's.id', '=', 'q.ra_shop_id')
            ->join('ra_marketing_plans as p', 'p.id', '=', 'q.plan_id')->whereIn('q.status', ['requested', 'subscribed'])
            ->orderByRaw("case when q.status = 'requested' then 0 else 1 end")->orderByDesc('q.id')->limit(200)
            ->get(['q.id', 'q.status', 'q.price_pence', 'q.created_at', 's.name as shop', 'p.name as plan']);
        return view('ra.marketing.admin_plans', ['plans' => RaMarketingPlans::plans(false), 'requests' => $requests,
            'due' => $requests->where('status', 'requested')->keyBy('id')->map(fn ($q) => RaBankTransfer::waitingFor((int) $q->id))->filter()]);
    }

    public function adminSavePlan(Request $r)
    {
        $admin = $this->superAdmin($r);
        $d = $r->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:80', 'service' => 'nullable|string|max:80', 'delivery' => 'nullable|string|max:20', 'summary' => 'nullable|string|max:255',
            'features' => 'nullable|string|max:3000', 'price' => 'nullable|numeric|min:0|max:100000', 'sort' => 'nullable|integer|min:0|max:999', 'active' => 'sometimes|boolean']);
        $row = ['name' => trim($d['name']), 'service' => trim((string) ($d['service'] ?? '')) ?: null, 'delivery' => trim((string) ($d['delivery'] ?? '')) ?: null, 'summary' => $d['summary'] ?? null, 'features' => $d['features'] ?? null,
            'price_pence' => isset($d['price']) && $d['price'] !== '' ? (int) round($d['price'] * 100) : null,
            'sort' => (int) ($d['sort'] ?? 0), 'active' => (bool) ($d['active'] ?? false), 'updated_at' => now()];
        if (!empty($d['id'])) {
            abort_unless(DB::table('ra_marketing_plans')->where('id', $d['id'])->exists(), 404);
            DB::table('ra_marketing_plans')->where('id', $d['id'])->update($row);
        } else {
            $row['key'] = Str::limit(Str::slug($row['name']), 30, '').'-'.Str::lower(Str::random(6));
            DB::table('ra_marketing_plans')->insert($row + ['created_at' => now()]);
        }
        DB::table('ra_audit_logs')->insert(['actor_id' => $admin->id, 'ra_shop_id' => null, 'action' => 'marketing.plan_saved',
            'details' => json_encode(['name' => $row['name'], 'price_pence' => $row['price_pence']]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Plan saved.');
    }

    /** Super Admin marks a request as subscribed (payment arranged outside the POS) or cancelled. */
    public function adminDecide(Request $r, int $id)
    {
        $admin = $this->superAdmin($r);
        $d = $r->validate(['status' => ['required', Rule::in(['subscribed', 'cancelled'])]]);
        $req = DB::table('ra_marketing_plan_requests')->where('id', $id)->first();
        abort_unless($req, 404);
        if ($d['status'] === 'subscribed' && ($due = RaBankTransfer::waitingFor($id))) return back()->withErrors(['status' => 'This shop is paying by bank transfer. Press Received on '.$due->reference.' under Bank payments once the money is in.']);
        if ($d['status'] === 'cancelled') RaBankTransfer::planStopped($id, (int) $admin->id);
        DB::table('ra_marketing_plan_requests')->where('id', $id)->update(['status' => $d['status'], 'decided_by' => $admin->id, 'decided_at' => now(), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $admin->id, 'ra_shop_id' => $req->ra_shop_id, 'action' => 'marketing.plan_'.$d['status'],
            'details' => json_encode(['request' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', $d['status'] === 'subscribed' ? 'Marked as subscribed.' : 'Request cancelled.');
    }
}
