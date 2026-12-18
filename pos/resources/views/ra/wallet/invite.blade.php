@extends('ra.layout')
@section('title', 'Invite shops')
@section('topbar', 'Invite shops')
@section('content')
@php $money = fn ($p) => \App\Services\RaWallet::money((int) $p); @endphp
<div class="pagehead"><div><span class="eyebrow">Invite</span>
@if($trader)
<h1>Invite shops for free</h1>
<p class="sub">Shops you invite use the Repair Access POS for free and buy their parts, accessories and devices only from you, not from other trade suppliers.</p>
@else
<h1>Invite shops and get credit</h1>
<p class="sub">Invite other repair shops the way you would invite a friend. When a shop you invited has been with Repair Access for a month, you get credit in your wallet to spend on any of our subscriptions.</p>
@endif
</div>@if($walletOn && auth()->user()->ra_role === 'owner')<a class="btn light" href="{{ route('ra.wallet') }}">Wallet</a>@endif</div>

<div class="card">
<h2>How inviting works</h2>
@if($trader)
<ol>
<li>Send an invite from <b>Invited shops</b> with the shop's name and email address.</li>
<li>The shop opens the link, sets up its account and uses the core POS free. It can only order trade stock from you.</li>
<li>You choose what they can buy and at which price list. You can pause their till if you need to.</li>
<li>Invited shops still pay for extras they choose themselves, such as a website, marketing or the AI agent.</li>
</ol>
@if($tradeInvites)<a class="btn primary" href="{{ route('ra.trade-invites.index') }}">Invite a shop</a>
@else<p class="muted">Invited shops are not switched on for your account yet. Ask Repair Access to turn them on.</p>@endif
@else
<ol>
<li>Share your invite link below with another repair shop.</li>
<li>They sign up with your link and Repair Access approves their shop.</li>
<li>After their first month, you get <b>{{ $credit ? $money($credit).' credit' : 'credit' }}</b> in your wallet{{ $credit ? '' : ' (the amount will be confirmed soon)' }}.</li>
<li>Your credit pays your Repair Access subscriptions first; anything left over is paid by card.</li>
</ol>
<label for="ra-invite-link"><b>Your invite link</b></label>
<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:6px">
<input id="ra-invite-link" value="{{ $inviteUrl }}" readonly style="flex:1;min-width:220px">
<button class="btn primary" type="button" onclick="const i=document.getElementById('ra-invite-link');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent='Copied'">Copy link</button>
</div>
@endif
</div>

@unless($trader)
<div class="card">
<h2>Shops you invited</h2>
@if($referrals->isEmpty())<p class="empty">No shops have joined with your link yet.</p>
@else
<div class="table-wrap"><table><thead><tr><th>Shop</th><th>Joined</th><th>Status</th><th>Credit</th></tr></thead><tbody>
@foreach($referrals as $r)
<tr><td>{{ $r->name }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->joined_at)->format('j M Y') }}</td>
<td>{{ $r->status === 'credited' ? 'Credit added' : ($r->shop_status === 'approved' ? 'In first month' : 'Waiting for approval') }}</td>
<td>{{ $r->credit_pence !== null ? $money($r->credit_pence) : '—' }}</td></tr>
@endforeach
</tbody></table></div>
@endif
</div>
@endunless
@endsection
