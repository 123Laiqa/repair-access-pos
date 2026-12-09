@extends('ra.layout')
@section('title', 'Live support')
@section('topbar', 'Live support')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin · Support</div><h1>Live support</h1>
<p class="sub">When a shop starts Live help, they read you an 8-digit code. Enter it to see their POS page, view only. You cannot click or type in their POS. Nothing is recorded.</p></div></div>
<div class="card" style="margin-bottom:18px"><h2>Join with a code</h2>
<form method="POST" action="{{ route('ra.admin.live_support.join') }}" class="form-grid" style="align-items:end">@csrf
<div class="field"><label for="ls-code">Code from the shop</label><input id="ls-code" name="code" inputmode="numeric" autocomplete="off" maxlength="20" placeholder="1234 5678" required></div>
<div><button class="btn" type="submit">View their POS</button></div>
</form>
<p class="tiny">Only use a code the shop gave you during this call. Five wrong codes pause joining for ten minutes.</p></div>
@if($mine->isNotEmpty())
<div class="card" style="margin-bottom:18px"><h2>Your open sessions</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Joined</th><th>Ends</th><th></th></tr></thead><tbody>
@foreach($mine as $m)<tr><td>{{ $m->shop_name }}</td><td>{{ \Illuminate\Support\Carbon::parse($m->joined_at)->format('H:i') }}</td><td>{{ \Illuminate\Support\Carbon::parse($m->expires_at)->format('H:i') }}</td><td><a class="btn small" href="{{ route('ra.admin.live_support.view', $m->id) }}">Open</a></td></tr>@endforeach
</tbody></table></div></div>
@endif
<div class="card"><h2>Recent sessions</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Support person</th><th>Joined</th><th>Ended</th><th>How it ended</th></tr></thead><tbody>
@forelse($recent as $s)<tr><td>{{ $s->shop_name }}</td><td>{{ $s->viewer }}</td><td>{{ $s->joined_at ? \Illuminate\Support\Carbon::parse($s->joined_at)->format('j M H:i') : '—' }}</td>
<td>{{ $s->ended_at ? \Illuminate\Support\Carbon::parse($s->ended_at)->format('H:i') : '—' }}</td><td>{{ $s->status === 'ended' ? str_replace('_', ' ', ucfirst($s->end_reason ?? 'ended')) : 'Live now' }}</td></tr>
@empty<tr><td colspan="5" class="empty">No sessions yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
