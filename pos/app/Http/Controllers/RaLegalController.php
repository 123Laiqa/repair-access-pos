<?php

namespace App\Http\Controllers;

use App\Services\RaCompanyDetails;
use Illuminate\Http\Request;

/**
 * Public Terms of service and Privacy policy for Repair Access (owner's request, 17 Dec 2026), and the Super Admin
 * page where the owner fills in the company details those pages name. The trial terms quoted on the pages come from
 * config/ra_trial.php, the same values the sign-up form shows, so the two cannot drift apart.
 */
class RaLegalController extends Controller
{
    public const PRIVACY_UPDATED = '30 December 2026';

    /** The terms page only: the price rise notice went from 30 to 35 days. */
    public const TERMS_UPDATED = '27 December 2026';

    private function data(): array
    {
        $t = config('ra_trial');
        $pence = (int) ($t['monthly_pence'] ?? 2000);

        return [
            'company' => RaCompanyDetails::all(),
            'price' => '£'.rtrim(rtrim(number_format($pence / 100, 2), '0'), '.'),
            'trialDays' => (int) ($t['trial_days'] ?? 30),
            'noChargeDays' => (int) ($t['no_charge_days'] ?? 7),
            'periodDays' => (int) ($t['period_days'] ?? 30),
            'leadDays' => (int) ($t['renewal_lead_days'] ?? 10),
            'retryDays' => (int) ($t['retry_every_days'] ?? 5),
            'noticeDays' => (int) ($t['notice_days'] ?? 30),
        ];
    }

    /** Words about recording who has a login at each shop: off until the owner has read them (config/ra_legal.php). Super Admin reads them in place with ?draft=1. */
    private function supportWords(string $updated): array
    {
        $on = (bool) config('ra_legal.support_access'); $u = request()->user();
        $draft = !$on && request()->boolean('draft') && $u && $u->ra_role === 'super_admin' && $u->ra_status === 'active';

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) config('ra_legal.support_access_updated'));

        return ['supportWords' => $on || $draft, 'draft' => $draft, 'updated' => $on && $day ? $day->format('j F Y') : $updated];
    }

    public function terms()
    {
        return view('ra.site.legal.terms', array_merge($this->data(), $this->supportWords(self::TERMS_UPDATED)));
    }

    public function privacy()
    {
        return view('ra.site.legal.privacy', array_merge($this->data(), $this->supportWords(self::PRIVACY_UPDATED)));
    }

    private function admin(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaCompanyDetails::installed(), 404);

        return (int) $u->id;
    }

    public function edit(Request $r)
    {
        $this->admin($r);

        return view('ra.admin_company_details', ['d' => RaCompanyDetails::all()]);
    }

    public function update(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate([
            'legal_name' => 'nullable|string|max:190',
            'registered_address' => 'nullable|string|max:500',
            'company_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 ]+$/'],
            'ico_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 ]+$/'],
            'contact_email' => 'nullable|email|max:190',
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\-]+$/'],
            'sales_site_host' => 'nullable|string|max:190',
        ], [
            'company_number.regex' => 'Use letters and numbers only for the company number.',
            'ico_number.regex' => 'Use letters and numbers only for the ICO number.',
            'contact_phone.regex' => 'Use numbers, spaces, + and brackets only for the phone number.',
        ]);
        $host = strtolower(trim((string) ($d['sales_site_host'] ?? '')));
        $host = preg_replace('~^https?://~', '', $host);
        $host = rtrim(explode('/', $host)[0], '.');
        if ($host !== '' && !RaCompanyDetails::validHost($host)) {
            return back()->withInput()->withErrors(['sales_site_host' => 'Enter the sales website address only, like example.co.uk.']);
        }
        $d['sales_site_host'] = $host;
        RaCompanyDetails::save($d, $actor);

        return redirect()->route('ra.admin.company')->with('message', 'Company details saved. The Terms and Privacy pages now show them.');
    }
}
