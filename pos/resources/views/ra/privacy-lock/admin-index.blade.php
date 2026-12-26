@extends('ra.layout')
@section('title','Privacy locks')
@section('topbar','Privacy locks')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin · Support</div><h1>Privacy locks</h1>
<p class="sub">Shops whose owner locked the POS. To restore, call the owner back on the number on file and check their code; a second Soft Access staff member then approves.</p></div></div>
@if(\App\Services\RaShutdown::anywhere())
<div class="card" style="margin-bottom:18px"><h2>Reopen with a backup code</h2><p>The owner reads out the backup code we emailed them. It is enough on its own, and works once.</p>
<form method="POST" action="{{ route('ra.admin.privacy_locks.passcode') }}" autocomplete="off" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">@csrf
<div class="field" style="margin:0;flex:1 1 220px"><label for="pl-pass">Backup code</label><input id="pl-pass" name="passcode" required maxlength="40" autocapitalize="characters" spellcheck="false"></div><button class="btn" type="submit">Reopen this shop</button></form></div>
@endif
<div class="card" style="margin-bottom:18px"><h2>Locked now</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Locked</th><th>Website</th><th>Restore progress</th><th></th></tr></thead><tbody>
@forelse($rows as $l)<tr><td>{{ $l->shop_name }}<div class="table-sub">ID {{ $l->shop_id }}</div></td><td>{{ \Carbon\Carbon::parse($l->locked_at)->format('j M Y H:i') }}</td>
<td>{{ $l->website_offline ? 'Offline' : (($l->website_mode ?? '') === 'pause' ? 'Online, new orders paused' : 'Online') }}</td><td><span class="pill {{ $l->status === 'verified' ? 'ok' : 'warn' }}">{{ $l->status === 'verified' ? 'Owner verified — needs second approval' : 'Needs owner verification' }}</span></td>
<td><a class="btn small" href="{{ route('ra.admin.privacy_locks.show', $l->id) }}">Open</a></td></tr>
@empty<tr><td colspan="5">No shop is locked.</td></tr>@endforelse
</tbody></table></div></div>
@if($recent->isNotEmpty())<div class="card"><h2>Recently restored</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Locked</th><th>Restored</th></tr></thead><tbody>
@foreach($recent as $l)<tr><td>{{ $l->shop_name }}</td><td>{{ \Carbon\Carbon::parse($l->locked_at)->format('j M Y H:i') }}</td><td>{{ \Carbon\Carbon::parse($l->restored_at)->format('j M Y H:i') }}</td></tr>@endforeach
</tbody></table></div></div>@endif
@endsection
