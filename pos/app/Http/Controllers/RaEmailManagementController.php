<?php

namespace App\Http\Controllers;

use App\Services\BusinessEmail\EmailTemplateCatalogue as Catalogue;
use App\Services\Email\RaEmailDesigns as Designs;
use App\Services\RaBusinessEmail;
use App\Services\RaEmailAutoReplies;
use App\Services\RaEmailManagement;
use App\Services\RaEmailTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

// POS admin: Email Management (templates, auto-replies, signatures, new addresses, drafts). 404 unless switched on.
final class RaEmailManagementController extends Controller
{
    public function __construct(private RaBusinessEmail $mail, private RaEmailManagement $mgmt, private RaEmailTemplates $templates)
    {
        abort_unless(RaEmailManagement::enabled(), 404);
    }

    private function member(Request $r)
    {
        abort_unless(RaBusinessEmail::member($r->user()) && $this->mail->hasAny($r->user()), 403);
        return $r->user();
    }

    private function manager(Request $r)
    {
        abort_unless(RaEmailTemplates::canManage($r->user()), 403);
        return $r->user();
    }

    private function owner(Request $r)
    {
        abort_unless(RaBusinessEmail::isOwner($r->user()), 403);
        return $r->user();
    }

    // ---- templates ----------------------------------------------------------------------------------------

    public function templates(Request $r)
    {
        $u = $this->manager($r);
        $q = (string) $r->query('q', '');
        $cat = array_key_exists((string) $r->query('category'), Catalogue::CATEGORIES) ? (string) $r->query('category') : '';
        return view('ra.business_email.templates', ['list' => $this->templates->list((int) $u->ra_shop_id, $q, $cat), 'q' => $q, 'category' => $cat,
            'defaults' => RaEmailTemplates::defaults((int) $u->ra_shop_id)] + $this->designChoice($r, (int) $u->ra_shop_id));
    }

    /**
     * RA_EMAIL_TEMPLATE_DESIGNS: the shop's saved design for the library, and the design being looked at (?design=, preview only).
     * @return array{designsOn:bool, designs:array, savedDesign:?string, design:?string}
     */
    private function designChoice(Request $r, int $shop): array
    {
        if (!Designs::libraryOn()) return ['designsOn' => false, 'designs' => [], 'savedDesign' => null, 'design' => null];
        $saved = Designs::librarySetting($shop)['design'];
        $want = (string) $r->query('design', '');
        return ['designsOn' => true, 'designs' => Designs::available(), 'savedDesign' => $saved,
            'design' => isset(Designs::available()[$want]) ? $want : $saved];
    }

    /** Save the design every library template is shown and sent in (owners and managers). */
    public function saveDesign(Request $r)
    {
        abort_unless(Designs::libraryOn(), 404);
        $u = $this->manager($r);
        $d = $r->validate(['design' => 'required|string|max:10']);
        Designs::saveLibrary((int) $u->ra_shop_id, (int) $u->id, $d['design']);
        return redirect()->route('ra.email.templates', array_filter(['category' => (string) $r->input('category', ''), 'q' => (string) $r->input('q', '')]))
            ->with('message', 'Your templates now use the '.Designs::DESIGNS[$d['design']].' design.');
    }

    public function preview(Request $r)
    {
        $u = $this->manager($r);
        $ref = (string) $r->query('ref', '');
        $t = $this->templates->find((int) $u->ra_shop_id, $ref);
        $values = Catalogue::samples();
        $shopValues = array_filter(RaEmailTemplates::shopValues((int) $u->ra_shop_id), fn ($v) => $v !== '');
        $choice = $this->designChoice($r, (int) $u->ra_shop_id);
        $out = RaEmailTemplates::render($t, $shopValues + $values, 'blank', $shopValues['shop_name'] ?? '', (int) $u->ra_shop_id, $choice['design'], true);
        return view('ra.business_email.template_preview', ['t' => $t, 'out' => $out, 'token' => $this->templates->previewToken($u, $ref),
            'events' => Catalogue::EVENTS, 'boxes' => $this->mail->mailboxesFor($u)->where('status', 'connected'), 'placeholders' => Catalogue::PLACEHOLDERS] + $choice);
    }

    /** The preview frame: the rendered HTML of a template with sample data, sandboxed so nothing in it can run. */
    /** Only people who may send from one of the shop's mailboxes. */
    private function sender(Request $r)
    {
        abort_unless(RaBusinessEmail::member($r->user()), 403);
        abort_if(app(RaEmailManagement::class)->sendable($r->user())->isEmpty(), 403);
        return $r->user();
    }

    public function customers(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'email' => 'nullable|string|max:190']);
        $u = $this->sender($r);
        if (filled($d['email'] ?? null)) return response()->json(['id' => \App\Services\RaEmailCustomerFill::byEmail($u, $d['email'])]);
        $q = (string) ($d['q'] ?? '');
        return response()->json(['customers' => array_merge(\App\Services\RaEmailCustomerFill::search($u, $q), \App\Services\RaEmailCustomerFill::searchSuppliers($u, $q))]);
    }

    public function customer(Request $r, int $id)
    {
        return response()->json(\App\Services\RaEmailCustomerFill::details($this->sender($r), $id));
    }

    public function supplier(Request $r, int $id)
    {
        return response()->json(\App\Services\RaEmailCustomerFill::supplier($this->sender($r), $id));
    }

    public function previewFrame(Request $r)
    {
        $u = $this->manager($r);
        $t = $this->templates->find((int) $u->ra_shop_id, (string) $r->query('ref', ''));
        $shopValues = array_filter(RaEmailTemplates::shopValues((int) $u->ra_shop_id), fn ($v) => $v !== '');
        $choice = $this->designChoice($r, (int) $u->ra_shop_id);
        $html = RaEmailTemplates::render($t, $shopValues + Catalogue::samples(), 'blank', $shopValues['shop_name'] ?? '', (int) $u->ra_shop_id, $choice['design'], true)['html'];
        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; sandbox"]);
    }

    public function copy(Request $r)
    {
        $id = $this->templates->copy($this->manager($r), (string) $r->input('ref', ''));
        return redirect()->route('ra.email.templates.edit', $id)->with('message', 'Your own copy is ready to edit.');
    }

    public function edit(Request $r, int $id)
    {
        $u = $this->manager($r);
        $t = $this->templates->find((int) $u->ra_shop_id, 'shop:'.$id);
        return view('ra.business_email.template_edit', ['t' => $t, 'categories' => Catalogue::CATEGORIES, 'placeholders' => Catalogue::PLACEHOLDERS]);
    }

    public function update(Request $r, int $id)
    {
        $this->templates->update($this->manager($r), $id, $r->only(['name', 'category', 'subject', 'body_html']));
        return redirect()->route('ra.email.templates.preview', ['ref' => 'shop:'.$id])->with('message', 'Template saved. Check the preview below.');
    }

    public function setDefault(Request $r)
    {
        $this->templates->setDefault($this->manager($r), (string) $r->input('target', ''), (string) $r->input('ref', ''), (string) $r->input('preview_token', ''));
        return back()->with('message', 'Default template saved.');
    }

    // ---- auto-replies (owner) -----------------------------------------------------------------------------

    public function autoReplies(Request $r)
    {
        $u = $this->owner($r);
        $shop = (int) $u->ra_shop_id;
        $choices = array_filter($this->templates->list($shop), function ($t) {
            preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $t['subject'].' '.$t['body_html'], $m);
            return trim($t['subject']) !== '' && !array_diff($m[1], Catalogue::AUTO_REPLY_PLACEHOLDERS);
        });
        return view('ra.business_email.auto_replies', ['rules' => RaEmailAutoReplies::rules($shop), 'log' => RaEmailAutoReplies::log($shop),
            'boxes' => $this->mail->mailboxesFor($u)->where('status', 'connected'), 'templates' => $choices, 'events' => Catalogue::EVENTS]);
    }

    public function storeRule(Request $r)
    {
        app(RaEmailAutoReplies::class)->create($this->owner($r), $r->only(['mailbox_id', 'name', 'trigger_type', 'keywords', 'event_key', 'template_ref']));
        return back()->with('message', 'Rule saved. It is switched off and in dry run until you change it.');
    }

    public function toggleRule(Request $r, int $id)
    {
        app(RaEmailAutoReplies::class)->setEnabled($this->owner($r), $id, $r->boolean('on'));
        return back()->with('message', $r->boolean('on') ? 'Rule switched on.' : 'Rule switched off.');
    }

    public function liveRule(Request $r, int $id)
    {
        app(RaEmailAutoReplies::class)->setLive($this->owner($r), $id, $r->boolean('live'), $r->boolean('confirm'));
        return back()->with('message', $r->boolean('live') ? 'Real replies are on for email received from now.' : 'Back in dry run: nothing will be sent.');
    }

    public function previewRule(Request $r, int $id)
    {
        $n = app(RaEmailAutoReplies::class)->previewNow($this->owner($r), $id);
        return back()->with('message', "Dry run checked the inbox: {$n['would_send']} would get a reply, {$n['skipped']} skipped. Nothing was sent.");
    }

    // ---- signature ----------------------------------------------------------------------------------------

    public function signature(Request $r)
    {
        $u = $this->member($r);
        $boxes = $this->mgmt->sendable($u);
        abort_if($boxes->isEmpty(), 403, 'You cannot send from any mailbox yet.');
        $mb = $boxes->firstWhere('id', (int) $r->query('mb')) ?? $boxes->first();
        return view('ra.business_email.signature', ['boxes' => $boxes, 'mb' => $mb, 'body' => $this->mgmt->signature($u, $mb->id),
            'suggested' => RaEmailManagement::suggestedSignature($u)]);
    }

    public function saveSignature(Request $r)
    {
        $d = $r->validate(['mailbox_id' => 'required|integer', 'body' => 'nullable|string|max:4000']);
        $this->mgmt->saveSignature($this->member($r), (int) $d['mailbox_id'], (string) ($d['body'] ?? ''));
        return redirect()->route('ra.email.signature', ['mb' => $d['mailbox_id']])->with('message', 'Signature saved.');
    }

    // ---- new business address (owner) --------------------------------------------------------------------

    public function newAddress(Request $r)
    {
        $u = $this->owner($r);
        $shop = (int) $u->ra_shop_id;
        return view('ra.business_email.new_address', ['domains' => RaEmailManagement::shopDomains($shop), 'usage' => RaEmailManagement::usage($shop),
            'requests' => RaEmailManagement::requests($shop), 'key' => Str::random(40)]);
    }

    public function requestAddress(Request $r)
    {
        $req = $this->mgmt->requestAddress($this->owner($r), (string) $r->input('local_part', ''), (string) $r->input('domain', ''), (string) $r->input('idempotency_key', ''), false, $r->filled('password') ? (string) $r->input('password') : null, $r->boolean('reset_existing'));
        $msg = match ($req->status) {
            'created' => 'The address was created and connected.',
            'blocked' => \App\Services\BusinessEmail\UnconfiguredMailboxProvisioner::MESSAGE,
            'failed' => 'The address could not be created: '.$req->last_error.' You can try again.',
            default => 'Your request is saved.',
        };
        $back = redirect()->route('ra.email.new-address')->with('message', $msg);
        // The new mailbox's password is shown once on the next page so the owner can use it on a phone or computer.
        return $this->mgmt->createdPassword !== null ? $back->with('mailbox_created', ['address' => $req->address, 'password' => $this->mgmt->createdPassword]) : $back;
    }

    public function retryAddress(Request $r, int $id)
    {
        $u = $this->owner($r);
        $req = \Illuminate\Support\Facades\DB::table('ra_email_provision_requests')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($req, 404);
        [$local, $domain] = explode('@', $req->address, 2);
        return $this->requestAddress($r->merge(['local_part' => $local, 'domain' => $domain, 'idempotency_key' => $req->idempotency_key]));
    }

    // ---- drafts list --------------------------------------------------------------------------------------

    public function drafts(Request $r, int $mb)
    {
        $box = $this->mail->access($r->user(), $mb, true, false);
        return view('ra.business_email.drafts', ['mb' => $box, 'drafts' => $this->mail->drafts($r->user(), $mb), 'boxes' => $this->mgmt->sendable($r->user()), 'canSend' => true]);
    }
}
