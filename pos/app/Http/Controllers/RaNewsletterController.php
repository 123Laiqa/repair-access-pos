<?php

namespace App\Http\Controllers;

use App\Services\RaNewsletter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// POS admin: newsletter subscribers and marketing emails (shop owner only), plus the public unsubscribe page.
final class RaNewsletterController extends Controller
{
    private function shop(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_role === 'owner' && $u->ra_status === 'active'
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $f = $r->validate(['q' => 'nullable|string|max:200', 'status' => 'nullable|in:all,subscribed,unsubscribed']);
        $status = $f['status'] ?? 'subscribed';
        $q = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when(filled($f['q'] ?? null), fn ($q) => $q->where('email', 'like', '%'.addcslashes(strtolower(trim($f['q'])), '%_\\').'%'));
        $rows = $q->orderByDesc('consent_at')->paginate(50)->withQueryString();
        $counts = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $campaigns = DB::table('ra_newsletter_campaigns')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(20)->get();
        return view('ra.newsletter.index', ['rows' => $rows, 'counts' => $counts, 'status' => $status, 'q' => $f['q'] ?? '',
            'campaigns' => $campaigns, 'captureOn' => RaNewsletter::enabled(), 'sendOn' => RaNewsletter::sendEnabled()]);
    }

    public function export(Request $r)
    {
        $shop = $this->shop($r);
        $rows = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->where('status', 'subscribed')->orderBy('email')
            ->get(['email', 'source', 'consent_at']);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['email', 'source', 'consent_at']);
        foreach ($rows as $row) fputcsv($out, [preg_match('/^[=+\-@]/', $row->email) ? "'".$row->email : $row->email, $row->source, $row->consent_at]);
        rewind($out);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => 'newsletter.exported',
            'details' => json_encode(['count' => $rows->count()]), 'created_at' => now(), 'updated_at' => now()]);
        return response(stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="newsletter-subscribers.csv"', 'Cache-Control' => 'no-store']);
    }

    public function unsubscribeOne(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $s = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($s, 404);
        RaNewsletter::unsubscribe($s, 'shop_admin');
        return back()->with('message', 'Unsubscribed '.$s->email.'. They will not receive marketing emails.');
    }

    public function compose(Request $r)
    {
        $shop = $this->shop($r);
        return view('ra.newsletter.compose', ['sendOn' => RaNewsletter::sendEnabled(), 'sender' => \App\Services\RaBusinessEmail::marketingMailbox($shop)?->email,
            'count' => DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->where('status', 'subscribed')->count()]);
    }

    public function send(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['subject' => 'required|string|min:3|max:150', 'body' => 'required|string|min:10|max:20000', 'confirm' => 'accepted']);
        $id = RaNewsletter::createCampaign($shop, (int) $r->user()->id, trim($d['subject']), trim($d['body']));
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => 'newsletter.campaign_created',
            'details' => json_encode(['campaign' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        $c = RaNewsletter::send($shop, $id);
        return redirect()->route('ra.newsletter.index')->with('message', "Sent to {$c->sent} of {$c->recipients}.".($c->status === 'sending' ? ' Use Continue sending for the rest.' : ''));
    }

    public function resume(Request $r, int $id)
    {
        $shop = $this->shop($r);
        if ($r->boolean('retry_failed')) {
            DB::table('ra_newsletter_deliveries')->where('campaign_id', $id)->where('status', 'failed')
                ->whereIn('campaign_id', DB::table('ra_newsletter_campaigns')->where('ra_shop_id', $shop)->select('id'))->update(['status' => 'pending', 'updated_at' => now()]);
        }
        $c = RaNewsletter::send($shop, $id);
        return back()->with('message', "Campaign: {$c->sent} sent, {$c->failed} failed, of {$c->recipients}.");
    }

    // Public unsubscribe: GET shows a confirmation (link scanners do not unsubscribe people); POST unsubscribes.
    public function publicShow(int $id, string $token)
    {
        $s = RaNewsletter::findByToken($id, $token);
        abort_unless($s, 404);
        $shopName = DB::table('ra_shops')->where('id', $s->ra_shop_id)->value('name');
        return response()->view('ra.newsletter.unsubscribe', ['s' => $s, 'shopName' => $shopName, 'done' => $s->status !== 'subscribed'])
            ->header('X-Robots-Tag', 'noindex');
    }

    public function publicUnsubscribe(int $id, string $token)
    {
        $s = RaNewsletter::findByToken($id, $token);
        abort_unless($s, 404);
        RaNewsletter::unsubscribe($s, 'email_link');
        $shopName = DB::table('ra_shops')->where('id', $s->ra_shop_id)->value('name');
        return response()->view('ra.newsletter.unsubscribe', ['s' => $s, 'shopName' => $shopName, 'done' => true])->header('X-Robots-Tag', 'noindex');
    }
}
