@extends('ra.layout')
@section('title', ($mgmt ?? false) ? 'Email Management' : 'Business Email')
@section('topbar', ($mgmt ?? false) ? 'Email Management' : 'Business Email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">{{ ($inboxFirst ?? false) ? 'Mailbox settings' : (($mgmt ?? false) ? 'Email Management' : 'Business Email') }}</div><h1>Mailboxes</h1>
<p class="sub">Read and send your shop's email from the POS.  {{ $owner ? 'Create or connect a mailbox, then choose which staff can use it.' : 'These mailboxes have been shared with you by the shop owner.' }}</p></div>
@if($owner)<div class="actions">@if($mgmt ?? false)<a class="btn" href="{{ route('ra.email.new-address') }}">+ Create email address</a><a class="btn light" href="{{ route('ra.email.connect') }}">Connect a mailbox from another provider</a>@else<a class="btn" href="{{ route('ra.email.connect') }}">Connect a mailbox</a>@endif</div>@endif</div>
@if($mgmt ?? false)@include('ra.business_email._hub', ['hub' => 'mailboxes'])
@if($owner && $usage)<p class="sub">{{ $usage['used'] }} of {{ $usage['limit'] }} mailboxes used · Storage: not reported yet</p>@endif
@endif
@if($inboxFirst ?? false)@php($openBox = \App\Services\RaPosMailbox::openFor(auth()->user(), $boxes))
@if($openBox)<p class="actions"><a class="btn light small" href="{{ route('ra.email.folder',[$openBox->id,'inbox']) }}">← Back to inbox</a></p>@endif
@endif
@if($posAddress ?? null)
<div class="card" style="margin-bottom:14px"><h2>Your POS mailbox: {{ $posAddress }}</h2>
@if($boxes->contains(fn ($b) => strtolower($b->email) === $posAddress && $b->status === 'connected'))<p class="sub">Connected. Website enquiries, quote requests and "can't find my device" forms arrive here.</p>
@elseif($posRequest && $posRequest->status === 'blocked')<p class="sub">Asked for, and waiting: creating addresses on your hosting is not switched on yet. It is created automatically once it is.</p>
@elseif($posRequest && $posRequest->status === 'failed')<p class="sub">Asked for, but it could not be created yet: {{ $posRequest->last_error }}</p>
@elseif($posRequest)<p class="sub">Asked for. It is connected here as soon as it is created.</p>
@else<p class="sub">This address is made for you when your shop is set up. Website enquiries go to it.@if($owner && ($mgmt ?? false)) <a href="{{ route('ra.email.new-address') }}">Set it up now</a>@endif</p>@endif
</div>
@endif
<div class="card"><div class="table-wrap"><table><thead><tr><th>Mailbox</th><th>Status</th><th>Used for</th><th></th></tr></thead><tbody>
@forelse($boxes as $b)<tr>
<td><div class="table-title">{{ $b->email }}</div>@if($b->display_name)<div class="table-sub">Sends as {{ $b->display_name }}</div>@endif</td>
<td><span class="pill {{ $b->status==='connected'?'active':'disabled' }}">{{ ucfirst($b->status) }}</span>@if($b->last_error)<div class="table-sub">{{ $b->last_error }}</div>@endif</td>
<td>{{ $b->marketing_sender ? 'Day-to-day email and marketing emails' : 'Day-to-day email' }}</td>
<td class="actions">@if($b->status==='connected')<a class="btn soft small" href="{{ route('ra.email.folder',[$b->id,'inbox']) }}">Open inbox</a>@endif
@if($owner)<a class="btn light small" href="{{ route('ra.email.settings',$b->id) }}">Settings &amp; staff</a>@endif</td></tr>
@empty<tr><td colspan="4"><div class="empty"><b>No mailboxes connected yet</b>Create an address on your shop's domain, or connect one you already have with its email address and password.</div></td></tr>@endforelse
</tbody></table></div></div>
@if($owner)@include('ra.business_email._guide', ['domain' => \App\Services\RaEmailManagement::verifiedDomains((int) auth()->user()->ra_shop_id)[0] ?? null, 'open' => $boxes->isEmpty()])@endif
@if($owner && !($mgmt ?? false))<p class="tiny">Creating a brand new email address on your hosting from the POS is not available yet. Create it with your email provider first, then connect it here.</p>@endif
@endsection
