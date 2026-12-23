<?php

namespace App\Http\Controllers;

use App\Services\RaBusinessEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// POS admin: Business Email (connected shop mailboxes). Owner manages; assigned staff read and send.
final class RaBusinessEmailController extends Controller
{
    public function __construct(private RaBusinessEmail $mail)
    {
        abort_unless(RaBusinessEmail::enabled(), 404);
    }

    private function owner(Request $r)
    {
        abort_unless(RaBusinessEmail::isOwner($r->user()), 403);
        return $r->user();
    }

    public function index(Request $r)
    {
        $u = $r->user();
        abort_unless(RaBusinessEmail::member($u), 403);
        $boxes = $this->mail->mailboxesFor($u);
        abort_unless($u->ra_role === 'owner' || $boxes->isNotEmpty(), 403, 'No mailbox has been shared with you yet.');
        // Owner, 18 Dec 2026: the Mailbox button opens a real inbox first (RA_EMAIL_INBOX_FIRST).
        if (\App\Services\RaPosMailbox::inboxFirst() && ($open = \App\Services\RaPosMailbox::openFor($u, $boxes))) {
            return redirect()->route('ra.email.folder', [$open->id, 'inbox']);
        }
        return $this->manage($r);
    }

    /** Mailboxes and their settings. With RA_EMAIL_INBOX_FIRST on, this sits behind the Settings link. */
    public function manage(Request $r)
    {
        $u = $r->user();
        abort_unless(RaBusinessEmail::member($u), 403);
        $boxes = $this->mail->mailboxesFor($u);
        abort_unless($u->ra_role === 'owner' || $boxes->isNotEmpty(), 403, 'No mailbox has been shared with you yet.');
        $shop = (int) $u->ra_shop_id;
        $posAddress = \App\Services\RaPosMailbox::inboxFirst() || \App\Services\RaPosMailbox::defaultOn() ? \App\Services\RaPosMailbox::address($shop) : null;
        $posRequest = $posAddress && \Illuminate\Support\Facades\Schema::hasTable('ra_email_provision_requests')
            ? DB::table('ra_email_provision_requests')->where('ra_shop_id', $shop)->where('address', $posAddress)->orderByDesc('id')->first() : null;
        $mgmt = \App\Services\RaEmailManagement::enabled();
        return view('ra.business_email.index', ['boxes' => $boxes, 'owner' => $u->ra_role === 'owner', 'mgmt' => $mgmt,
            'usage' => $mgmt ? \App\Services\RaEmailManagement::usage((int) $u->ra_shop_id) : null,
            'inboxFirst' => \App\Services\RaPosMailbox::inboxFirst(), 'posAddress' => $posAddress, 'posRequest' => $posRequest]);
    }

    public function connectForm(Request $r)
    {
        $u = $this->owner($r);
        $own = \App\Services\RaEmailManagement::enabled() ? \App\Services\RaEmailManagement::shopDomains((int) $u->ra_shop_id) : [];
        return view('ra.business_email.connect', ['mb' => null, 'ownDomains' => $own, 'posAddress' => \App\Services\RaPosMailbox::address((int) $u->ra_shop_id)]);
    }

    public function connect(Request $r)
    {
        $u = $this->owner($r);
        $in = $r->only(['email', 'display_name', 'imap_host', 'imap_port', 'imap_encryption', 'smtp_host', 'smtp_port', 'smtp_encryption', 'username', 'password']);
        // An address on the shop's own domain hosted with us: the POS fills in the servers (owner, 19 Dec call).
        if (!filled($in['imap_host'] ?? null) && ($srv = \App\Services\RaEmailManagement::hostedServer((int) $u->ra_shop_id, (string) ($in['email'] ?? '')))) {
            $in = $srv + array_filter($in, fn ($v) => $v !== null && $v !== '');
            $in['display_name'] = $in['display_name'] ?? DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name');
        }
        $id = $this->mail->connect($u, $in);
        return redirect()->route('ra.email.settings', $id)->with('message', 'Mailbox connected. Choose which staff can use it.');
    }

    public function settings(Request $r, int $mb)
    {
        $u = $this->owner($r);
        $box = $this->mail->access($u, $mb, false, false);
        $assigned = DB::table('ra_business_mailbox_users')->join('users', 'users.id', '=', 'ra_business_mailbox_users.user_id')
            ->where('mailbox_id', $box->id)->orderBy('users.name')->get(['users.id', 'users.name', 'users.email', 'users.ra_role', 'ra_business_mailbox_users.can_send']);
        $staff = DB::table('users')->where('ra_shop_id', $u->ra_shop_id)->where('ra_status', 'active')->whereNull('deleted_at')
            ->whereNotIn('ra_role', ['owner', 'super_admin'])->whereNotIn('id', $assigned->pluck('id'))->orderBy('name')->get(['id', 'name', 'ra_role']);
        $dns = $r->boolean('check_dns') ? $this->mail->dnsReadiness($u, $mb) : null;
        return view('ra.business_email.settings', ['mb' => $box, 'assigned' => $assigned, 'staff' => $staff, 'dns' => $dns,
            'hosted' => \App\Services\RaEmailManagement::hostedServer((int) $u->ra_shop_id, (string) $box->email) !== null]);
    }

    public function reconnect(Request $r, int $mb)
    {
        $this->mail->reconnect($this->owner($r), $mb, $r->only(['display_name', 'imap_host', 'imap_port', 'imap_encryption', 'smtp_host', 'smtp_port', 'smtp_encryption', 'username', 'password']));
        return back()->with('message', 'Connection checked and saved.');
    }

    /** Owner, 19 Dec call: change the password of a mailbox on our own hosting from inside the POS. */
    public function password(Request $r, int $mb)
    {
        $made = app(\App\Services\RaEmailManagement::class)->changeHostedPassword($this->owner($r), $mb, $r->input('new_password'));
        $back = back()->with('message', 'Password changed. The POS keeps using the mailbox; update it on any phone or computer that also uses this address.');
        return $made !== null ? $back->with('mailbox_password', $made) : $back;
    }

    public function disconnect(Request $r, int $mb)
    {
        $this->mail->disconnect($this->owner($r), $mb);
        return redirect()->route('ra.email.index')->with('message', 'Mailbox disconnected. Its password has been removed from the POS.');
    }

    public function marketing(Request $r, int $mb)
    {
        $this->mail->setMarketingSender($this->owner($r), $mb, $r->boolean('on'));
        return back()->with('message', $r->boolean('on') ? 'Marketing emails will be sent from this mailbox.' : 'Marketing emails will use the POS sender again.');
    }

    public function assign(Request $r, int $mb)
    {
        $d = $r->validate(['user_id' => 'required|integer']);
        $this->mail->assign($this->owner($r), $mb, (int) $d['user_id'], $r->boolean('can_send'));
        return back()->with('message', 'Access saved.');
    }

    public function unassign(Request $r, int $mb, int $user)
    {
        $this->mail->unassign($this->owner($r), $mb, $user);
        return back()->with('message', 'Access removed.');
    }

    public function folder(Request $r, int $mb, string $folder)
    {
        $box = $this->mail->access($r->user(), $mb, false, false);
        $page = max(1, (int) $r->query('page', 1));
        $q = (string) $r->query('q', '');
        $data = $box->status === 'connected' ? $this->mail->list($r->user(), $mb, $folder, $page, $q) : ['total' => 0, 'items' => [], 'per_page' => 25, 'search' => ''];
        return view('ra.business_email.folder', ['mb' => $box, 'folder' => $folder, 'page' => $page, 'data' => $data,
            'boxes' => $this->mail->mailboxesFor($r->user()), 'canSend' => $this->canSend($r->user(), $box)]);
    }

    public function message(Request $r, int $mb, string $folder, int $uid)
    {
        $box = $this->mail->access($r->user(), $mb);
        return view('ra.business_email.message', ['mb' => $box, 'folder' => $folder, 'm' => $this->mail->message($r->user(), $mb, $folder, $uid),
            'canSend' => $this->canSend($r->user(), $box)]);
    }

    public function attachment(Request $r, int $mb, string $folder, int $uid, string $aid)
    {
        $a = $this->mail->attachment($r->user(), $mb, $folder, $uid, $aid);
        $name = Str::ascii(preg_replace('/[\x00-\x1f"\\\\\/]+/', '_', $a['name'])) ?: 'attachment';
        return response($a['content'], 200, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    private function canSend($u, object $box): bool
    {
        return $u->ra_role === 'owner' || (bool) DB::table('ra_business_mailbox_users')->where('mailbox_id', $box->id)->where('user_id', $u->id)->value('can_send');
    }

    public function compose(Request $r, int $mb)
    {
        $box = $this->mail->access($r->user(), $mb, true);
        $q = $r->validate(['mode' => 'nullable|in:new,reply,replyall,forward', 'folder' => 'nullable|in:inbox,sent', 'uid' => 'nullable|integer|min:1', 'draft' => 'nullable|integer',
            'template' => 'nullable|string|max:80']);
        $mode = $q['mode'] ?? 'new';
        $pre = ['to' => '', 'cc' => '', 'subject' => '', 'body' => '', 'attachments' => []];
        $draftId = null;
        if (!empty($q['draft'])) {
            $d = $this->mail->draft($r->user(), $mb, (int) $q['draft']);
            $draftId = $d->id; $mode = $d->mode; $q['folder'] = $d->source_folder; $q['uid'] = $d->source_uid;
            $pre = ['to' => $d->to, 'cc' => $d->cc, 'subject' => $d->subject, 'body' => $d->body, 'body_html' => $d->body_html ?? null, 'attachments' => []];
            if ($mode === 'forward' && $d->source_uid) $pre['attachments'] = $this->mail->prefill($r->user(), $mb, 'forward', $d->source_folder ?? 'inbox', (int) $d->source_uid)['attachments'];
        } elseif ($mode !== 'new') {
            abort_unless(!empty($q['uid']), 404);
            $pre = $this->mail->prefill($r->user(), $mb, $mode, $q['folder'] ?? 'inbox', (int) $q['uid']);
        }
        $extra = ['mgmt' => false, 'fromBoxes' => collect(), 'templates' => [], 'templateRef' => null];
        if (\App\Services\RaEmailManagement::enabled()) {
            $mgmt = app(\App\Services\RaEmailManagement::class);
            $lib = app(\App\Services\RaEmailTemplates::class);
            $extra = ['mgmt' => true, 'fromBoxes' => $mode === 'new' ? $mgmt->sendable($r->user()) : collect(),
                'templates' => $lib->list((int) $r->user()->ra_shop_id), 'templateRef' => null];
            if (!empty($q['template'])) {
                // "Use a template": insert the rendered text; anything the POS cannot fill in shows as [placeholder] to complete.
                $t = $lib->find((int) $r->user()->ra_shop_id, (string) $q['template']);
                $out = \App\Services\RaEmailTemplates::render($t, \App\Services\RaEmailTemplates::shopValues((int) $r->user()->ra_shop_id)
                    + ['staff_name' => (string) $r->user()->name, 'signature' => (string) ($mgmt->signature($r->user(), $box->id) ?? '')], 'marker');
                if ($out['subject'] !== '' && $mode === 'new') $pre['subject'] = $out['subject'];
                $quoted = $pre['body']; // the designed box adds the template itself, above any quoted message
                $pre['body'] = $out['text'].($pre['body'] !== '' ? "\n".$pre['body'] : '');
                $extra['templateRef'] = $t['ref'];
                if (\App\Services\RaEmailCompose::enabled()) $extra['insertTemplate'] = $t['ref'];
            } elseif (!$draftId && ($sig = $mgmt->signature($r->user(), $box->id))) {
                $pre['body'] = ($mode === 'new' ? "\n\n" : '')."\n-- \n".$sig.$pre['body'];
            }
        }
        if (\App\Services\RaEmailCompose::enabled()) {
            $extra['editor'] = \App\Services\RaEmailCompose::editor($r->user(), (int) $box->id);
            $extra['quoted'] = $quoted ?? $pre['body'];
        }
        return view('ra.business_email.compose', ['mb' => $box, 'mode' => $mode, 'folder' => $q['folder'] ?? 'inbox', 'uid' => $q['uid'] ?? null,
            'pre' => $pre, 'draftId' => $draftId, 'token' => Str::random(40), 'drafts' => $this->mail->drafts($r->user(), $mb),
            'maxFiles' => (int) config('ra_business_email.max_attachments', 5)] + $extra);
    }

    public function send(Request $r, int $mb)
    {
        $r->validate(['attachments' => 'nullable|array|max:'.(int) config('ra_business_email.max_attachments', 5),
            'attachments.*' => 'file|max:'.(int) config('ra_business_email.max_attachment_kb', 10240),
            'forward_attachments' => 'nullable|array|max:20', 'forward_attachments.*' => 'string|regex:/^[0-9]{1,3}$/']);
        $in = $r->only(['to', 'cc', 'subject', 'body', 'body_html', 'client_token', 'mode', 'folder', 'uid', 'forward_attachments', 'draft_id']);
        if (!\App\Services\RaEmailCompose::enabled()) unset($in['body_html']);
        if ($r->input('action') === 'draft') {
            $id = $this->mail->saveDraft($r->user(), $mb, $in);
            return redirect()->route('ra.email.compose', [$mb, 'draft' => $id])->with('message', 'Draft saved. Attachments are added when you send.');
        }
        // From selector (Email Management, new emails only): send from another mailbox this person may send from.
        // The send re-checks access to that mailbox; the draft saved under this mailbox is removed once sent.
        $target = $mb;
        if (\App\Services\RaEmailManagement::enabled() && ($in['mode'] ?? 'new') === 'new' && filled($r->input('from_mailbox'))) {
            $target = (int) $r->input('from_mailbox');
        }
        if ($target !== $mb) {
            $this->mail->access($r->user(), $target, true);
            $draftId = $in['draft_id'] ?? null;
            unset($in['draft_id']);
            $this->mail->send($r->user(), $target, $in, (array) $r->file('attachments', []));
            if (filled($draftId)) $this->mail->deleteDraft($r->user(), $mb, (int) $draftId);
        } else {
            $this->mail->send($r->user(), $mb, $in, (array) $r->file('attachments', []));
        }
        return redirect()->route('ra.email.folder', [$target, 'inbox'])->with('message', 'Email sent.');
    }

    public function deleteDraft(Request $r, int $mb, int $draft)
    {
        $this->mail->deleteDraft($r->user(), $mb, $draft);
        return redirect()->route('ra.email.compose', $mb)->with('message', 'Draft deleted.');
    }
}
