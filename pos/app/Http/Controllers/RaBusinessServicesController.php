<?php

namespace App\Http\Controllers;

use App\Services\RaCrmPortal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** "My Business Services": the shop's view of what Soft Access does for it, held in the office CRM. */
final class RaBusinessServicesController extends RaOperationsController
{
    public const CATEGORIES = ['storefront_change' => 'Website / storefront change', 'website' => 'Website problem', 'pos_support' => 'POS help',
        'app' => 'App', 'marketing' => 'Social media & marketing', 'seo' => 'SEO', 'ads' => 'Google Ads', 'integration' => 'Marketplace / integration',
        'billing' => 'Billing question', 'other' => 'Something else'];

    public function index(Request $request, RaCrmPortal $crm)
    {
        $this->member($request, ['owner', 'manager']);
        abort_unless($crm->configured(), 404);
        $u = $request->user();
        $me = $crm->get($u, 'me');
        $services = $me['ok'] ? $crm->get($u, 'services', ['per_page' => 50]) : $me;
        $tickets = $me['ok'] ? $crm->get($u, 'tickets', ['per_page' => 30]) : $me;
        $assets = $me['ok'] ? $crm->get($u, 'assets', ['per_page' => 20]) : $me;
        $metrics = $me['ok'] ? $crm->get($u, 'metrics', ['per_page' => 6]) : $me;
        $invoices = $me['ok'] && ($me['data']['user']['all_branches'] ?? false) ? $crm->get($u, 'invoices', ['per_page' => 12]) : ['ok' => false, 'data' => [], 'stale' => false, 'error' => 'not_owner', 'status' => 0, 'synced_at' => null];
        return response()->view('ra.business.index', ['me' => $me, 'services' => $services, 'tickets' => $tickets, 'assets' => $assets, 'metrics' => $metrics, 'invoices' => $invoices,
            'categories' => self::CATEGORIES, 'idem' => (string) Str::uuid()])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, RaCrmPortal $crm, string $ref)
    {
        $this->member($request, ['owner', 'manager']);
        abort_unless($crm->configured() && preg_match('/^T-\d{1,10}$/', $ref), 404);
        $ticket = $crm->get($request->user(), 'tickets/' . $ref);
        if (!$ticket['ok'] && $ticket['status'] === 404) abort(404);
        return response()->view('ra.business.show', ['ticket' => $ticket, 'ref' => $ref])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, RaCrmPortal $crm)
    {
        $this->member($request, ['owner', 'manager']);
        abort_unless($crm->configured(), 404);
        $data = $request->validate(['subject' => 'required|string|max:190', 'description' => 'required|string|max:10000',
            'category' => 'required|in:' . implode(',', array_keys(self::CATEGORIES)), 'branch_id' => 'nullable|integer',
            'idempotency_key' => 'required|uuid']);
        $res = $crm->post($request->user(), 'tickets', ['subject' => $data['subject'], 'description' => $data['description'],
            'category' => $data['category'], 'branch_id' => $data['branch_id'] ?? null], $data['idempotency_key']);
        if (!$res['ok']) {
            // Not accepted: keep what they typed and the same key, so trying again cannot create a duplicate.
            return back()->withInput()->withErrors(['crm' => $this->message($res['error'])]);
        }
        return redirect()->route('ra.business.show', $res['data']['id'])->with('message', 'Request ' . $res['data']['id'] . ' received by Soft Access.');
    }

    public function reply(Request $request, RaCrmPortal $crm, string $ref)
    {
        $this->member($request, ['owner', 'manager']);
        abort_unless($crm->configured() && preg_match('/^T-\d{1,10}$/', $ref), 404);
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $res = $crm->post($request->user(), 'tickets/' . $ref . '/replies', $data);
        if (!$res['ok']) return back()->withInput()->withErrors(['crm' => $this->message($res['error'])]);
        return back()->with('message', 'Your reply was sent.');
    }

    public function approval(Request $request, RaCrmPortal $crm, int $asset)
    {
        $this->member($request, ['owner', 'manager']);
        abort_unless($crm->configured(), 404);
        $res = $crm->get($request->user(), 'assets/' . $asset);
        if (!$res['ok'] && $res['status'] === 404) abort(404);
        return response()->view('ra.business.approval', ['asset' => $res])->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, RaCrmPortal $crm, int $asset, int $version)
    {
        $this->member($request, ['owner', 'manager']);
        abort_unless($crm->configured(), 404);
        $data = $request->validate(['decision' => 'required|in:approved,changes_requested', 'comment' => 'nullable|required_if:decision,changes_requested|string|max:5000']);
        $res = $crm->post($request->user(), "assets/{$asset}/versions/{$version}/decisions", $data);
        if (!$res['ok']) {
            $msg = $res['status'] === 409 ? 'A newer version was uploaded since you opened this page. Please look at the latest one.' : $this->message($res['error']);
            return back()->withInput()->withErrors(['crm' => $msg]);
        }
        return redirect()->route('ra.business')->with('message', $data['decision'] === 'approved' ? "Approved version {$version}. Thank you!" : 'Your changes were sent to Soft Access.');
    }

    private function message(?string $code): string
    {
        return match ($code) {
            'unreachable' => 'Soft Access could not be reached, so nothing was sent. Please try again in a few minutes.',
            'portal_disabled' => 'Business Services is turned off for this shop. Contact Soft Access.',
            'shop_not_mapped' => 'This shop is not linked to a Soft Access account yet.',
            'branch_forbidden', 'no_branch_access' => 'You can only raise requests for your own branch.',
            default => 'Soft Access did not accept the request (' . ($code ?: 'error') . '). Nothing was sent.',
        };
    }
}
