@extends('ra.layout')
@section('title','Mailbox settings')
@section('topbar','Business Email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Business Email</div><h1>{{ $mb->email }}</h1>
<p class="sub"><span class="pill {{ $mb->status==='connected'?'active':'disabled' }}">{{ ucfirst($mb->status) }}</span>
@if($mb->last_checked_at) Last checked {{ \Illuminate\Support\Carbon::parse($mb->last_checked_at)->format('j M Y H:i') }}.@endif</p></div>
<div class="actions">@if($mb->status==='connected')<a class="btn soft" href="{{ route('ra.email.folder',[$mb->id,'inbox']) }}">Open inbox</a>@endif <a class="btn light" href="{{ route(\App\Services\RaPosMailbox::inboxFirst() ? 'ra.email.manage' : 'ra.email.index') }}">All mailboxes</a></div></div>

<div class="card"><h2>Staff who can use this mailbox</h2>
<p class="sub">You (the owner) can always open it. Staff only see the mailboxes you share with them. Removing someone also deletes their unsent drafts.</p>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Role</th><th>Access</th><th></th></tr></thead><tbody>
@forelse($assigned as $a)<tr><td><div class="table-title">{{ $a->name }}</div><div class="table-sub">{{ $a->email }}</div></td><td>{{ ucfirst($a->ra_role) }}</td><td>{{ $a->can_send ? 'Read and send' : 'Read only' }}</td>
<td><form method="post" action="{{ route('ra.email.unassign',[$mb->id,$a->id]) }}" onsubmit="return confirm('Remove access for {{ e($a->name) }}?')">@csrf<button class="btn danger small" type="submit">Remove</button></form></td></tr>
@empty<tr><td colspan="4">Not shared with any staff yet.</td></tr>@endforelse
</tbody></table></div>
@if($staff->isNotEmpty())<form method="post" action="{{ route('ra.email.assign',$mb->id) }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-top:14px">@csrf
<div><label for="user_id">Add staff</label><select id="user_id" name="user_id">@foreach($staff as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->ra_role }})</option>@endforeach</select></div>
<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="can_send" value="1" checked style="width:auto;min-height:0"> Can send</label>
<button class="btn" type="submit">Give access</button></form>@endif
</div>

<div class="card"><h2>Email sending checks</h2>
@if($dns)<p class="sub">{{ $dns['note'] }}</p><div class="table-wrap"><table><thead><tr><th>Check</th><th>Result</th><th>Details</th></tr></thead><tbody>
@foreach($dns['checks'] as $c)<tr><td>{{ $c['label'] }}</td><td><span class="pill {{ $c['ok']?'active':'pending' }}">{{ $c['ok']?'OK':'Check' }}</span></td><td style="overflow-wrap:anywhere">{{ $c['detail'] }}</td></tr>@endforeach
</tbody></table></div>
@else<p class="sub">Check that {{ substr(strrchr($mb->email,'@'),1) }} has the records receivers look for (MX, SPF, DKIM, DMARC). This only reads public DNS; nothing is changed.</p>
<a class="btn soft" href="{{ route('ra.email.settings',[$mb->id,'check_dns'=>1]) }}">Run checks</a>@endif
</div>

<div class="card"><h2>Marketing emails</h2>
@if($mb->marketing_sender)<p>Newsletter emails are sent from this mailbox, so replies arrive here.</p>
<form method="post" action="{{ route('ra.email.marketing',$mb->id) }}">@csrf<input type="hidden" name="on" value="0"><button class="btn light" type="submit">Stop using for marketing</button></form>
@else<p class="sub">Send newsletter emails to your subscribers from this address instead of the POS's own sender.</p>
@if($mb->status==='connected')<form method="post" action="{{ route('ra.email.marketing',$mb->id) }}">@csrf<input type="hidden" name="on" value="1"><button class="btn soft" type="submit">Use for marketing emails</button></form>@endif
@endif</div>

@if($hosted ?? false)
{{-- Owner, 19 Dec call: our own hosted mailboxes never show server settings; the password can be changed here. --}}
@if(session('mailbox_password'))<div class="card" data-mailbox-password style="border:2px solid var(--green,#16a34a)"><h2>New password for {{ $mb->email }}</h2>
<p>Password: <code style="font-size:18px;user-select:all">{{ session('mailbox_password') }}</code></p><p class="tiny">Shown once. Copy it now if you also use this address on a phone or computer.</p></div>@endif
<div class="card" data-hosted-password><h2>Change password</h2>
<p class="sub">Changes the password on Repair Access hosting and keeps this mailbox working in the POS. Leave it empty and the POS makes a strong one for you.</p>
<form method="post" action="{{ route('ra.email.password',$mb->id) }}" autocomplete="off" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">@csrf
<div><label for="new_password">New password</label><input id="new_password" name="new_password" type="password" minlength="12" maxlength="64" autocomplete="new-password" placeholder="Leave empty to make one"></div>
<button class="btn" type="submit" onclick="return confirm('Change the password for {{ e($mb->email) }}? Phones or computers using the old password will need the new one.')">Change password</button></form>
@error('new_password')<p class="error">{{ $message }}</p>@enderror
</div>
@endif
<div class="card"><h2>{{ $mb->status==='connected' ? 'Check or update connection' : 'Reconnect' }}</h2>
<p class="sub">Leave the password empty to keep the saved one. The POS logs in again before saving any change.</p>
<form method="post" action="{{ route('ra.email.reconnect',$mb->id) }}" autocomplete="off">@csrf
<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px">
<div><label for="display_name">Name people see</label><input id="display_name" name="display_name" maxlength="120" value="{{ old('display_name',$mb->display_name) }}"></div>
@if($hosted ?? false)
<div><label for="password">Password (only if it was changed outside the POS)</label><input id="password" name="password" type="password" maxlength="300" autocomplete="new-password"></div>
</div>
@else
<div><label for="username">Username</label><input id="username" name="username" maxlength="190" value="{{ old('username',$mb->username) }}"></div>
<div><label for="password">New password</label><input id="password" name="password" type="password" maxlength="300" autocomplete="new-password"></div><div></div>
<div><label for="imap_host">IMAP server</label><input id="imap_host" name="imap_host" value="{{ old('imap_host',$mb->imap_host) }}"></div>
<div><label for="imap_port">IMAP port</label><input id="imap_port" name="imap_port" type="number" value="{{ old('imap_port',$mb->imap_port) }}"></div>
<div><label for="smtp_host">SMTP server</label><input id="smtp_host" name="smtp_host" value="{{ old('smtp_host',$mb->smtp_host) }}"></div>
<div><label for="smtp_port">SMTP port</label><input id="smtp_port" name="smtp_port" type="number" value="{{ old('smtp_port',$mb->smtp_port) }}"></div>
</div>
@endif
<input type="hidden" name="imap_encryption" value="{{ $mb->imap_encryption }}"><input type="hidden" name="smtp_encryption" value="{{ $mb->smtp_encryption }}">
<p class="actions" style="margin-top:14px"><button class="btn" type="submit">Check and save</button></p></form>
@if($mb->status==='connected')<hr class="separator">
<form method="post" action="{{ route('ra.email.disconnect',$mb->id) }}" onsubmit="return confirm('Disconnect {{ e($mb->email) }}? The password is removed from the POS. Emails stay in the mailbox itself.')">@csrf
<button class="btn danger" type="submit">Disconnect mailbox</button> <span class="tiny">Emails are not deleted; they stay with your email provider.</span></form>@endif
</div>
@endsection
